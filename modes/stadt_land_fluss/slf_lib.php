<?php
// Version 1.2
// Stadt Land Fluss: Hilfsfunktionen für Buchstabe, Normalisierung, Auswertung und Punkte.

const SLF_BUCHSTABEN = 'ABCDEFGHIJKLMNOPRSTUVWZ';
const SLF_MAX_KAT = 12;
const SLF_MAX_LEN = 80;
const SLF_NACHLAUF = 10;
const SLF_PUNKTE_GUELTIG = 10;
const SLF_PUNKTE_EINZIG = 5;

// Alle Tabellen von Stadt Land Fluss, einmal pro Aufruf geprüft (legt sie bei Bedarf selbst an)
function slf_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slf_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase ENUM('lobby', 'schreiben', 'stopp', 'abstimmung', 'auswertung') NOT NULL DEFAULT 'lobby',
        runde INT NOT NULL DEFAULT 0,
        buchstabe CHAR(1) NULL,
        kategorien TEXT NULL,
        stopp_am DATETIME NULL,
        ende_am DATETIME NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slf_antworten (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        discord_id VARCHAR(32) NOT NULL,
        kat_index INT NOT NULL,
        antwort VARCHAR(80) NOT NULL,
        gueltig TINYINT(1) NOT NULL DEFAULT 0,
        punkte INT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_antwort (room_id, runde, discord_id, kat_index),
        KEY idx_runde (room_id, runde)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slf_stimmen (
        antwort_id INT NOT NULL,
        discord_id VARCHAR(32) NOT NULL,
        wert TINYINT NOT NULL,
        PRIMARY KEY (antwort_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slf_punkte (
        room_id INT NOT NULL,
        discord_id VARCHAR(32) NOT NULL,
        punkte INT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slf_vorschlaege (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        username VARCHAR(100) NOT NULL DEFAULT '',
        text VARCHAR(60) NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'offen',
        erstellt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_room_status (room_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Die Tabellen brauchen dieselbe Sortierung wie die kr_-Tabellen, sonst scheitern JOINs mit Fehler 1267
    foreach (['kr_slf_game', 'kr_slf_antworten', 'kr_slf_stimmen', 'kr_slf_punkte', 'kr_slf_vorschlaege'] as $tab) {
        $st = db()->prepare("SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $st->execute([$tab]);
        if ($st->fetchColumn() !== 'utf8mb4_unicode_ci') {
            db()->exec("ALTER TABLE `$tab` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        }
    }
    $fertig = true;
}

function slf_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Raumstatus holen; legt ihn bei Bedarf an
function slf_game(int $roomId): array {
    slf_q('INSERT IGNORE INTO kr_slf_game (room_id) VALUES (?)', [$roomId]);
    return slf_q('SELECT * FROM kr_slf_game WHERE room_id = ?', [$roomId])->fetch();
}

function slf_kategorien(array $g): array {
    $k = json_decode((string)($g['kategorien'] ?? ''), true);
    return is_array($k) ? $k : [];
}

// Eingabe des Hosts in eine Liste umwandeln: JSON-Array oder Zeilen/Kommas, ohne Dubletten
function slf_kat_parsen(string $roh): array {
    $liste = json_decode($roh, true);
    if (!is_array($liste)) $liste = preg_split('/[\r\n,]+/', $roh);
    $kat = [];
    foreach ($liste as $k) {
        $k = trim((string)$k);
        if ($k === '' || mb_strlen($k, 'UTF-8') > 30 || in_array(mb_strtolower($k, 'UTF-8'), array_map(fn($x) => mb_strtolower($x, 'UTF-8'), $kat), true)) continue;
        $kat[] = $k;
    }
    return $kat;
}

// Vergleichsform einer Antwort: Groß/Klein und Leerzeichen egal
function slf_norm(string $text): string {
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)), 'UTF-8');
}

function slf_startet_mit(string $antwort, string $buchstabe): bool {
    return $antwort !== '' && mb_strtoupper(mb_substr($antwort, 0, 1, 'UTF-8'), 'UTF-8') === $buchstabe;
}

// Auswertung einer Runde: gültig = passender Buchstabe und mehr Up- als Downvotes.
// Einzigartig = keine andere Antwort in derselben Kategorie ist gleich.
// Haben alle anwesenden Spieler alle fremden Antworten bewertet?
function slf_alle_gestimmt(int $roomId, int $runde): bool {
    $gesamt = (int)slf_q('SELECT COUNT(*) FROM kr_room_players p
        JOIN kr_slf_antworten a ON a.room_id = p.room_id AND a.runde = ? AND a.discord_id COLLATE utf8mb4_unicode_ci <> p.discord_id COLLATE utf8mb4_unicode_ci
        WHERE p.room_id = ? AND p.last_seen > NOW() - INTERVAL 10 SECOND', [$runde, $roomId])->fetchColumn();
    if ($gesamt === 0) return false;
    $abgegeben = (int)slf_q('SELECT COUNT(*) FROM kr_slf_stimmen s
        JOIN kr_slf_antworten a ON a.id = s.antwort_id
        JOIN kr_room_players p ON p.room_id = a.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = s.discord_id COLLATE utf8mb4_unicode_ci
        WHERE a.room_id = ? AND a.runde = ? AND a.discord_id <> s.discord_id
          AND p.last_seen > NOW() - INTERVAL 10 SECOND', [$roomId, $runde])->fetchColumn();
    return $abgegeben >= $gesamt;
}

// Wechsel von Abstimmung zu Auswertung, nur einmal; danach werden die Punkte berechnet
function slf_abschliessen(int $roomId): void {
    $g = slf_game($roomId);
    $wechsel = slf_q("UPDATE kr_slf_game SET phase = 'auswertung' WHERE room_id = ? AND phase = 'abstimmung'", [$roomId])->rowCount();
    if ($wechsel === 1) slf_auswerten($roomId, (int)$g['runde'], (string)$g['buchstabe']);
}

function slf_auswerten(int $roomId, int $runde, string $buchstabe): void {
    $rows = slf_q('SELECT a.id, a.kat_index, a.discord_id, a.antwort,
            COALESCE(SUM(CASE WHEN s.wert = 1 THEN 1 ELSE 0 END), 0) AS up,
            COALESCE(SUM(CASE WHEN s.wert = -1 THEN 1 ELSE 0 END), 0) AS down
        FROM kr_slf_antworten a
        LEFT JOIN kr_slf_stimmen s ON s.antwort_id = a.id
        WHERE a.room_id = ? AND a.runde = ?
        GROUP BY a.id, a.kat_index, a.discord_id, a.antwort', [$roomId, $runde])->fetchAll();

    $zaehl = [];
    foreach ($rows as $r) {
        $key = $r['kat_index'] . '|' . slf_norm($r['antwort']);
        $zaehl[$key] = ($zaehl[$key] ?? 0) + 1;
    }

    foreach ($rows as $r) {
        $gueltig = slf_startet_mit($r['antwort'], $buchstabe) && (int)$r['up'] > (int)$r['down'];
        $punkte = 0;
        if ($gueltig) {
            $punkte = SLF_PUNKTE_GUELTIG;
            if ($zaehl[$r['kat_index'] . '|' . slf_norm($r['antwort'])] === 1) $punkte += SLF_PUNKTE_EINZIG;
        }
        slf_q('UPDATE kr_slf_antworten SET gueltig = ?, punkte = ? WHERE id = ?', [$gueltig ? 1 : 0, $punkte, $r['id']]);
        if ($punkte > 0) {
            slf_q('INSERT INTO kr_slf_punkte (room_id, discord_id, punkte) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE punkte = punkte + VALUES(punkte)', [$roomId, $r['discord_id'], $punkte]);
        }
    }
}
