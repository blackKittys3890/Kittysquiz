<?php
// Version 1.1
// Emoji-Erklärer mit Saboteur: Tabellen, Begriffe, Eingabeprüfung und Spiellogik.

function emo_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function emo_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_emo_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'aus',
        runde INT NOT NULL DEFAULT 0,
        begriff_idx INT NOT NULL DEFAULT -1,
        erklaerer VARCHAR(190) NULL,
        emojis VARCHAR(120) NULL,
        gefangen VARCHAR(190) NULL,
        gewinner VARCHAR(12) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_emo_rollen (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        saboteur TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_emo_raten (
        room_id INT NOT NULL,
        runde INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        text VARCHAR(60) NOT NULL,
        richtig TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, runde, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_emo_stimmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        waehler VARCHAR(190) NOT NULL,
        ziel VARCHAR(190) NOT NULL,
        UNIQUE KEY uq_emo_stimme (room_id, runde, waehler)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

// Begriffe, die der Erklärer mit Emojis umschreibt
function emo_begriffe(): array {
    return [
        'Katze', 'Hund', 'Pizza', 'Regenschirm', 'Fußball', 'Schneemann', 'Weihnachtsbaum', 'Geburtstag',
        'Klassenfahrt', 'Bus', 'Zug', 'Flugzeug', 'Schiff', 'Fahrrad', 'Mond', 'Regenbogen', 'Vulkan',
        'Strand', 'Eisbär', 'Pinguin', 'Schildkröte', 'Biene', 'Schmetterling', 'Delfin', 'Elefant',
        'Giraffe', 'Krokodil', 'Kaffee', 'Schokolade', 'Eis', 'Burger', 'Pommes', 'Brezel', 'Banane',
        'Karotte', 'Gitarre', 'Klavier', 'Kino', 'Popcorn', 'Zauberer', 'Ritter', 'Drache', 'Pirat',
        'Astronaut', 'Roboter', 'Geist', 'Vampir', 'Feuerwehr', 'Krankenhaus', 'Bibliothek', 'Zirkus',
        'Achterbahn', 'Leuchtturm', 'Urlaub', 'Hochzeit', 'Handy', 'Computer', 'Kopfhörer', 'Zahnbürste',
        'Schnee', 'Gewitter', 'Hitze', 'Müdigkeit', 'Verschlafen', 'Lachen', 'Wecker', 'Kochen',
        'Schwimmbad', 'Campingzelt', 'Lagerfeuer', 'Taschenlampe', 'Rucksack', 'Schlüssel', 'Brille',
        'Ananas', 'Tomate', 'Zitrone', 'Melone', 'Brokkoli', 'Käse', 'Honig', 'Nudeln', 'Suppe', 'Keks',
        'Muffin', 'Donut', 'Waffel', 'Eule', 'Frosch', 'Affe', 'Löwe', 'Tiger', 'Pferd', 'Kuh', 'Schwein',
        'Huhn', 'Ente', 'Hase', 'Maus', 'Ameise', 'Spinne', 'Qualle', 'Oktopus', 'Wal', 'Haifisch',
        'Seestern', 'Kaktus', 'Palme', 'Pilz', 'Rose', 'Tulpe', 'Sonnenblume', 'Insel', 'Eisenbahn',
        'Hubschrauber', 'Rakete', 'Fallschirm', 'Luftballon', 'Bett', 'Sofa', 'Badewanne', 'Kühlschrank',
        'Herd', 'Besen', 'Glühbirne', 'Schere', 'Hammer', 'Radiergummi', 'Buch', 'Zeitung', 'Briefkasten',
        'Telefon', 'Kamera', 'Lupe', 'Kerze', 'Sanduhr', 'Kompass', 'Landkarte', 'Flagge', 'Krone', 'Schatz',
        'Diamant', 'Münze', 'Geschenk', 'Konfetti', 'Feuerwerk', 'Tasse', 'Teller', 'Gabel', 'Schuh', 'Mütze',
        'Regenmantel', 'Sonnenbrille', 'Kleid', 'Socke', 'Schnecke', 'Igel',
    ];
}

// Vergleichsform: Kleinbuchstaben, Umlaute aufgelöst, nur a–z und 0–9
function emo_norm(string $s): string {
    $s = strtr(mb_strtolower(trim($s), 'UTF-8'), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    return preg_replace('/[^a-z0-9]/', '', $s);
}

// Richtig, wenn gleich oder mit kleinem Tippfehler
function emo_richtig(string $tipp, string $begriff): bool {
    $a = emo_norm($tipp);
    $b = emo_norm($begriff);
    if ($a === '' || $b === '') return false;
    if ($a === $b) return true;
    return levenshtein($a, $b) <= max(1, intdiv(strlen($b), 3));
}

// Emojis prüfen: 1 bis 3 Einträge, je höchstens 8 Zeichen, keine Buchstaben oder Ziffern
function emo_emojis_pruefen(string $roh): ?string {
    $teile = preg_split('/\s+/u', trim($roh), -1, PREG_SPLIT_NO_EMPTY);
    if (!$teile || count($teile) > 3) return null;
    foreach ($teile as $t) {
        if (mb_strlen($t, 'UTF-8') > 8 || preg_match('/[A-Za-z0-9]/', $t)) return null;
    }
    return implode(' ', $teile);
}

function emo_anzahl(int $n): int {
    return $n >= 10 ? 2 : 1;
}

function emo_spieler(int $roomId): array {
    return emo_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND (discord_id LIKE 'bot\\_%' OR last_seen > NOW() - INTERVAL 60 SECOND)
        ORDER BY username", [$roomId])->fetchAll();
}

// Bots spielen mit: Bot-Erklärer setzt Emojis, Bots raten und stimmen zufällig, mit einer Wahrscheinlichkeit pro Aufruf
function emo_bots_tick(int $roomId): void {
    $g = emo_q('SELECT phase, runde, erklaerer, begriff_idx FROM kr_emo_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g) return;
    $runde = (int)$g['runde'];
    $begriffe = emo_begriffe();
    if ($g['phase'] === 'erklaeren') {
        if (str_starts_with((string)$g['erklaerer'], 'bot_') && random_int(1, 3) === 1) {
            $vorrat = ['🍕', '🐶', '🌊', '🚀', '🎸', '🌳', '🎨', '🎈', '📚', '⚽'];
            shuffle($vorrat);
            $ok = emo_emojis_pruefen(implode('', array_slice($vorrat, 0, 3)));
            if ($ok !== null) {
                emo_q("UPDATE kr_emo_game SET emojis = ?, phase = 'raten' WHERE room_id = ? AND phase = 'erklaeren'", [$ok, $roomId]);
            }
        }
    } elseif ($g['phase'] === 'raten') {
        $rollen = emo_q('SELECT discord_id, saboteur FROM kr_emo_rollen WHERE room_id = ?', [$roomId])->fetchAll();
        $getippt = array_map(fn($r) => (string)$r['discord_id'], emo_q('SELECT discord_id FROM kr_emo_raten WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll());
        foreach ($rollen as $r) {
            $id = (string)$r['discord_id'];
            if (!str_starts_with($id, 'bot_') || $id === (string)$g['erklaerer'] || in_array($id, $getippt, true) || random_int(1, 3) !== 1) continue;
            $kennt = (int)$r['saboteur'] === 0 && random_int(0, 1) === 1;
            $text = $kennt ? $begriffe[(int)$g['begriff_idx']] : $begriffe[random_int(0, count($begriffe) - 1)];
            $richtig = emo_richtig($text, $begriffe[(int)$g['begriff_idx']]) ? 1 : 0;
            emo_q('INSERT INTO kr_emo_raten (room_id, runde, discord_id, text, richtig) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE text = VALUES(text), richtig = VALUES(richtig)', [$roomId, $runde, $id, $text, $richtig]);
        }
        $getippt = (int)emo_q('SELECT COUNT(*) FROM kr_emo_raten WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
        $zuTippen = (int)emo_q('SELECT COUNT(*) FROM kr_emo_rollen WHERE room_id = ?', [$roomId])->fetchColumn() - 1;
        if ($getippt >= $zuTippen) emo_q("UPDATE kr_emo_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'raten'", [$roomId]);
    } elseif ($g['phase'] === 'abstimmung') {
        $ids = array_map(fn($r) => (string)$r['discord_id'], emo_q('SELECT discord_id FROM kr_emo_rollen WHERE room_id = ?', [$roomId])->fetchAll());
        $gewaehlt = array_map(fn($r) => (string)$r['waehler'], emo_q('SELECT waehler FROM kr_emo_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll());
        foreach ($ids as $id) {
            if (!str_starts_with($id, 'bot_') || in_array($id, $gewaehlt, true) || random_int(1, 3) !== 1) continue;
            $andere = array_values(array_diff($ids, [$id]));
            if (!$andere) continue;
            $ziel = $andere[random_int(0, count($andere) - 1)];
            emo_q('INSERT INTO kr_emo_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$roomId, $runde, $id, $ziel]);
        }
        $gezaehlt = (int)emo_q('SELECT COUNT(*) FROM kr_emo_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
        if ($gezaehlt >= count($ids)) emo_auszaehlen($roomId);
    }
}

function emo_neue_runde(int $roomId): bool {
    $spieler = emo_spieler($roomId);
    if (count($spieler) < 3) return false;
    $ids = array_map(fn($p) => (string)$p['discord_id'], $spieler);
    shuffle($ids);
    $saboteure = array_slice($ids, 0, emo_anzahl(count($ids)));
    $crew = array_values(array_diff($ids, $saboteure));
    $erklaerer = $crew[array_rand($crew)];
    $begriff = random_int(0, count(emo_begriffe()) - 1);
    emo_q('DELETE FROM kr_emo_rollen WHERE room_id = ?', [$roomId]);
    foreach ($ids as $id) {
        emo_q('INSERT INTO kr_emo_rollen (room_id, discord_id, saboteur) VALUES (?, ?, ?)',
            [$roomId, $id, in_array($id, $saboteure, true) ? 1 : 0]);
    }
    emo_q("UPDATE kr_emo_game SET phase = 'erklaeren', runde = runde + 1, begriff_idx = ?, erklaerer = ?,
        emojis = NULL, gefangen = NULL, gewinner = NULL WHERE room_id = ?", [$begriff, $erklaerer, $roomId]);
    return true;
}

function emo_auszaehlen(int $roomId): void {
    $runde = (int)emo_q('SELECT runde FROM kr_emo_game WHERE room_id = ?', [$roomId])->fetchColumn();
    $zaehl = emo_q('SELECT ziel, COUNT(*) AS n FROM kr_emo_stimmen WHERE room_id = ? AND runde = ? GROUP BY ziel ORDER BY n DESC',
        [$roomId, $runde])->fetchAll();
    $gefangen = null;
    if ($zaehl && (count($zaehl) === 1 || (int)$zaehl[0]['n'] > (int)$zaehl[1]['n'])) $gefangen = (string)$zaehl[0]['ziel'];
    $istSaboteur = $gefangen !== null
        && (int)emo_q('SELECT saboteur FROM kr_emo_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $gefangen])->fetchColumn() === 1;
    emo_q("UPDATE kr_emo_game SET phase = 'ende', gefangen = ?, gewinner = ? WHERE room_id = ? AND phase = 'abstimmung'",
        [$gefangen, $istSaboteur ? 'crew' : 'saboteur', $roomId]);
}
