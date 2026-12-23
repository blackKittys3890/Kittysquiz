<?php
// Version 1.3
// Montagsmaler: Hilfsfunktionen für Runden, Begriffe, Maler-Reihenfolge, Teams und Punkte.

const MM_PUNKTE = 1;          // Punkte pro Team, das richtig rät
const MM_ZEIT_STANDARD = 60;  // Sekunden pro Runde, falls nicht eingestellt
const MM_TEAM_MIN = 2;        // Mindestens so viele Spieler pro Team

function mm_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function mm_game(int $roomId): array {
    mm_q('INSERT IGNORE INTO kr_mm_game (room_id) VALUES (?)', [$roomId]);
    return mm_q('SELECT * FROM kr_mm_game WHERE room_id = ?', [$roomId])->fetch();
}

// Vergleichsform: Groß/Klein und Leerzeichen egal
function mm_norm(string $text): string {
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)), 'UTF-8');
}

// Legt die Zähltabelle für KI-Prüfungen selbst an, einmal pro Seitenaufruf
function mm_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec('CREATE TABLE IF NOT EXISTS kr_mm_ki (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        typ VARCHAR(10) NOT NULL,
        erstellt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_mm_ki (room_id, discord_id, typ, runde)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fertig = true;
}

// Bots füllen Teams nur auf. Sie malen nicht und raten nicht.
function mm_ist_bot(string $discordId): bool {
    return str_starts_with($discordId, 'bot_');
}

// Zeichen-Abstand (Levenshtein) für Tippfehler
function mm_abstand(string $a, string $b): int {
    $a = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY);
    $b = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY);
    $n = count($a);
    $m = count($b);
    if ($n === 0) return $m;
    if ($m === 0) return $n;
    $prev = range(0, $m);
    for ($i = 1; $i <= $n; $i++) {
        $cur = [$i];
        for ($j = 1; $j <= $m; $j++) {
            $kosten = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
            $cur[$j] = min($prev[$j] + 1, $cur[$j - 1] + 1, $prev[$j - 1] + $kosten);
        }
        $prev = $cur;
    }
    return $prev[$m];
}

// Erlaubter Abstand: kurze Wörter streng, lange etwas nachsichtiger
function mm_toleranz(string $wort): int {
    $len = mb_strlen($wort, 'UTF-8');
    return $len <= 4 ? 0 : ($len <= 7 ? 1 : 2);
}

// Richtig, wenn gleich oder nur knapp daneben. Unklare Fälle gehen an die KI.
function mm_ist_treffer(string $wort, string $versuch, int $roomId, int $runde, string $me): bool {
    $v = mm_norm($versuch);
    // Erst gleich oder knapp daneben, in beiden Sprachen
    foreach (mm_formen($wort) as $form) {
        $w = mm_norm($form);
        if ($w === $v || mm_abstand($w, $v) <= mm_toleranz($w)) return true;
    }
    // Sonst unklare Fälle an die KI, nur mit dem Originalwort
    $w = mm_norm($wort);
    $abstand = mm_abstand($w, $v);
    if ($abstand > max(3, intdiv(mb_strlen($w, 'UTF-8'), 2))) return false;
    return mm_ki_pruefen($w, $v, $roomId, $runde, $me);
}

// Das Wort und seine Übersetzung in der anderen Sprache. Beide Listen sind gleich aufgebaut.
function mm_formen(string $wort): array {
    $liste = require __DIR__ . '/mm_words.php';
    $formen = [$wort];
    $klein = mb_strtolower(trim($wort), 'UTF-8');
    foreach (['de' => 'en', 'en' => 'de'] as $von => $nach) {
        $i = null;
        foreach ($liste[$von] as $idx => $eintrag) {
            if (mb_strtolower($eintrag, 'UTF-8') === $klein) { $i = $idx; break; }
        }
        if ($i !== null && isset($liste[$nach][$i])) $formen[] = $liste[$nach][$i];
    }
    return array_values(array_unique($formen));
}

// KI-Prüfung über Groq. Eigener Schlüssel des Spielers: 5 pro Runde.
// Server-Schlüssel (MM_GROQ_KEY in config.php): 2 pro Runde, 8 pro Spiel und global begrenzt.
function mm_ki_pruefen(string $wort, string $versuch, int $roomId, int $runde, string $me): bool {
    $eigen = ak_get($me, 'groq');
    if ($eigen) {
        $key = $eigen;
        $typ = 'eigen';
        $rundeMax = 5;
        $spielMax = null;
    } else {
        $key = defined('MM_GROQ_KEY') ? (string)MM_GROQ_KEY : '';
        if ($key === '') return false;
        $typ = 'server';
        $rundeMax = 2;
        $spielMax = 8;
    }

    $inRunde = (int)mm_q('SELECT COUNT(*) FROM kr_mm_ki WHERE room_id = ? AND discord_id = ? AND runde = ? AND typ = ?',
        [$roomId, $me, $runde, $typ])->fetchColumn();
    if ($inRunde >= $rundeMax) return false;

    if ($spielMax !== null) {
        $imSpiel = (int)mm_q('SELECT COUNT(*) FROM kr_mm_ki WHERE room_id = ? AND discord_id = ? AND typ = ?',
            [$roomId, $me, $typ])->fetchColumn();
        if ($imSpiel >= $spielMax) return false;
        if (!rate_hit('mm_ki_server', 200, 3600)) return false;
    }

    mm_q('INSERT INTO kr_mm_ki (room_id, runde, discord_id, typ) VALUES (?, ?, ?, ?)', [$roomId, $runde, $me, $typ]);

    try {
        $antwort = ak_chat('groq', $key,
            'Du prüfst Ratelösungen für ein Zeichenspiel. Antworte nur mit JA oder NEIN. '
            . 'JA nur, wenn der Versuch dasselbe Wort meint und nur Tipp- oder Rechtschreibfehler enthält.',
            "Gesuchtes Wort: $wort\nVersuch: $versuch", 5);
    } catch (Throwable $e) {
        return false;
    }
    return mb_strtoupper(trim($antwort), 'UTF-8') === 'JA';
}

// Feste Begriffe der Sprache plus die vom Host eingegebenen Begriffe des Raums
function mm_woerter(int $roomId, string $sprache): array {
    $liste = require __DIR__ . '/mm_words.php';
    $feste = $liste[$sprache === 'en' ? 'en' : 'de'];
    $eigene = mm_q('SELECT wort FROM kr_mm_woerter WHERE room_id = ?', [$roomId])->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_unique(array_merge($feste, $eigene)));
}

// Spieler mit Team, feste Reihenfolge für die Maler-Rotation
function mm_spieler(int $roomId): array {
    $alle = mm_q('SELECT discord_id, username, team_id, last_seen > NOW() - INTERVAL 10 SECOND AS online
        FROM kr_room_players WHERE room_id = ? AND team_id IS NOT NULL AND last_seen > NOW() - INTERVAL 10 SECOND ORDER BY discord_id', [$roomId])->fetchAll();
    // Bots malen nie, also nicht in der Malerreihenfolge
    return array_values(array_filter($alle, fn($s) => !mm_ist_bot((string)$s['discord_id'])));
}

function mm_maler(int $roomId, int $runde): ?string {
    $sp = mm_spieler($roomId);
    if (!$sp || $runde < 1) return null;
    return (string)$sp[($runde - 1) % count($sp)]['discord_id'];
}

// null = bereit, sonst ein Fehlercode für die Seite
function mm_teams_fehler(int $roomId): ?string {
    $teams = mm_q('SELECT id FROM kr_teams WHERE room_id = ?', [$roomId])->fetchAll(PDO::FETCH_COLUMN);
    if (count($teams) < 2) return 'teams_zu_wenig';
    foreach ($teams as $tid) {
        $n = (int)mm_q('SELECT COUNT(*) FROM kr_room_players WHERE room_id = ? AND team_id = ?', [$roomId, $tid])->fetchColumn();
        if ($n < MM_TEAM_MIN) return 'team_zu_klein';
    }
    return null;
}

// Haben alle Teams mit Spielern in dieser Runde richtig geraten?
function mm_alle_getroffen(int $roomId, int $runde): bool {
    // Nur Teams mit echten Spielern zählen, Bot-Teams könnten nie raten
    $teams = (int)mm_q("SELECT COUNT(DISTINCT team_id) FROM kr_room_players WHERE room_id = ? AND team_id IS NOT NULL AND LEFT(discord_id, 4) <> 'bot_'", [$roomId])->fetchColumn();
    $treffer = (int)mm_q('SELECT COUNT(*) FROM kr_mm_treffer WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
    return $teams > 0 && $treffer >= $teams;
}

// Runde beenden, nur einmal: danach ist das Wort offen
function mm_runde_ende(int $roomId): void {
    mm_q("UPDATE kr_mm_game SET phase = 'auswertung' WHERE room_id = ? AND phase = 'malen'", [$roomId]);
}
