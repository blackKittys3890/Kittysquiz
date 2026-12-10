<?php
// Version 1.2
// Stille Post Extrem, Unter-Modus Klassisch: Tabellen, Wortliste und Schrittlogik.
// Jede Kette beginnt mit einem Wort und wechselt dann zwischen Zeichnen und Beschreiben.

function sp_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

const SP_SCHRITT_MS = 60000;
const SP_MAX_BILD = 400000;

function sp_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sp_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'aus',
        runde INT NOT NULL DEFAULT 0,
        schritt INT NOT NULL DEFAULT 0,
        n INT NOT NULL DEFAULT 0,
        ende_ms BIGINT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sp_spieler (
        room_id INT NOT NULL,
        runde INT NOT NULL,
        pos INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        PRIMARY KEY (room_id, runde, pos)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sp_eintraege (
        room_id INT NOT NULL,
        runde INT NOT NULL,
        kette INT NOT NULL,
        schritt INT NOT NULL,
        autor VARCHAR(190) NOT NULL,
        inhalt MEDIUMTEXT NOT NULL,
        PRIMARY KEY (room_id, runde, kette, schritt)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sp_einstellung (
        room_id INT NOT NULL PRIMARY KEY,
        modus VARCHAR(12) NOT NULL DEFAULT 'klassisch'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

function sp_woerter(): array {
    return [
        'Katze', 'Hund', 'Pizza', 'Regenschirm', 'Fußball', 'Schneemann', 'Weihnachtsbaum', 'Geburtstag',
        'Klassenfahrt', 'Bus', 'Flugzeug', 'Schiff', 'Fahrrad', 'Mond', 'Regenbogen', 'Vulkan', 'Strand',
        'Eisbär', 'Pinguin', 'Schildkröte', 'Biene', 'Schmetterling', 'Delfin', 'Elefant', 'Giraffe',
        'Krokodil', 'Kaffee', 'Schokolade', 'Burger', 'Banane', 'Gitarre', 'Kino', 'Zauberer', 'Ritter',
        'Drache', 'Pirat', 'Astronaut', 'Roboter', 'Leuchtturm', 'Achterbahn', 'Lagerfeuer', 'Taschenlampe',
        'Campingzelt', 'Wecker', 'Gewitter', 'Schnee', 'Handy', 'Brille', 'Rucksack', 'Schlüssel',
    ];
}

// Modi: klassisch, daumenkino (drei Bilder pro Zeichenschritt), tinte (Bild nur kurz sichtbar)
const SP_MODI = ['klassisch', 'daumenkino', 'tinte'];

// Typ des Schritts. Klassisch: 0 Wort, ungerade Zeichnen, gerade Beschreiben.
// Daumenkino: nach dem Wort je drei Bilder, dann eine Beschreibung.
function sp_typ(int $schritt, string $modus = 'klassisch'): string {
    if ($schritt === 0) return 'wort';
    if ($modus === 'daumenkino') return ((($schritt - 1) % 4) < 3) ? 'bild' : 'text';
    return $schritt % 2 === 1 ? 'bild' : 'text';
}

// Bildnummer innerhalb des Zeichenblocks (nur Daumenkino), sonst null
function sp_frame(int $schritt, string $modus = 'klassisch'): ?int {
    if ($modus !== 'daumenkino' || $schritt === 0) return null;
    return sp_typ($schritt, $modus) === 'bild' ? (($schritt - 1) % 4) : null;
}

function sp_modus_von(int $roomId): string {
    $m = sp_q('SELECT modus FROM kr_sp_einstellung WHERE room_id = ?', [$roomId])->fetchColumn();
    return ($m !== false && in_array((string)$m, SP_MODI, true)) ? (string)$m : 'klassisch';
}

function sp_zeit_ms(): int {
    return (int)round(microtime(true) * 1000);
}

function sp_spieler(int $roomId): array {
    return sp_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND (discord_id LIKE 'bot\\_%' OR last_seen > NOW() - INTERVAL 60 SECOND)
        ORDER BY username", [$roomId])->fetchAll();
}

// Bots spielen mit: sie schreiben Wörter und reichen leere Bilder ein, mit einer Wahrscheinlichkeit pro Aufruf
const SP_BOT_BILD = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

function sp_bots_tick(int $roomId): void {
    $g = sp_q('SELECT * FROM kr_sp_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g || $g['phase'] !== 'laufen') return;
    $runde = (int)$g['runde'];
    $n = (int)$g['n'];
    $s = (int)$g['schritt'];
    $modus = sp_modus_von($roomId);
    $typ = sp_typ($s, $modus);
    foreach (sp_q("SELECT pos, discord_id FROM kr_sp_spieler WHERE room_id = ? AND runde = ? AND discord_id LIKE 'bot\\_%'", [$roomId, $runde])->fetchAll() as $b) {
        if (random_int(1, 2) !== 1) continue;
        // Kette, an der dieser Bot im aktuellen Schritt arbeitet: Position (c + s) mod n
        $kette = (((int)$b['pos'] - $s) % $n + $n) % $n;
        $inhalt = match ($typ) {
            'wort' => sp_woerter()[random_int(0, count(sp_woerter()) - 1)],
            'text' => sp_woerter()[random_int(0, count(sp_woerter()) - 1)],
            default => SP_BOT_BILD,
        };
        sp_q('INSERT IGNORE INTO kr_sp_eintraege (room_id, runde, kette, schritt, autor, inhalt) VALUES (?, ?, ?, ?, ?, ?)',
            [$roomId, $runde, $kette, $s, (string)$b['discord_id'], $inhalt]);
    }
    sp_pruefe($roomId);
}

function sp_neue_runde(int $roomId): bool {
    $spieler = sp_spieler($roomId);
    $n = count($spieler);
    if ($n < 3) return false;
    $runde = (int)sp_q('SELECT runde FROM kr_sp_game WHERE room_id = ?', [$roomId])->fetchColumn() + 1;
    $ids = array_map(fn($p) => (string)$p['discord_id'], $spieler);
    shuffle($ids);
    foreach ($ids as $pos => $id) {
        sp_q('INSERT INTO kr_sp_spieler (room_id, runde, pos, discord_id) VALUES (?, ?, ?, ?)', [$roomId, $runde, $pos, $id]);
    }
    sp_q("UPDATE kr_sp_game SET phase = 'laufen', runde = ?, schritt = 0, n = ?, ende_ms = ? WHERE room_id = ?",
        [$runde, $n, sp_zeit_ms() + SP_SCHRITT_MS, $roomId]);
    return true;
}

// Schritt abschließen, sobald alle abgegeben haben oder die Zeit um ist
function sp_pruefe(int $roomId): void {
    $g = sp_q('SELECT * FROM kr_sp_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g || $g['phase'] !== 'laufen') return;
    $runde = (int)$g['runde'];
    $n = (int)$g['n'];
    $s = (int)$g['schritt'];
    $eingegangen = (int)sp_q('SELECT COUNT(*) FROM kr_sp_eintraege WHERE room_id = ? AND runde = ? AND schritt = ?',
        [$roomId, $runde, $s])->fetchColumn();
    if ($eingegangen < $n && sp_zeit_ms() <= (int)$g['ende_ms']) return;

    // Fehlende Beiträge bleiben leer, damit die Kette weitergeht
    for ($c = 0; $c < $n; $c++) {
        $autor = sp_autor($roomId, $runde, $c, $s, $n);
        sp_q('INSERT IGNORE INTO kr_sp_eintraege (room_id, runde, kette, schritt, autor, inhalt) VALUES (?, ?, ?, ?, ?, ?)',
            [$roomId, $runde, $c, $s, $autor, '']);
    }
    $ns = $s + 1;
    if ($ns >= $n) {
        sp_q("UPDATE kr_sp_game SET phase = 'ende', schritt = ?, ende_ms = 0 WHERE room_id = ?", [$s, $roomId]);
    } else {
        sp_q('UPDATE kr_sp_game SET schritt = ?, ende_ms = ? WHERE room_id = ?', [$ns, sp_zeit_ms() + SP_SCHRITT_MS, $roomId]);
    }
}

// Wer arbeitet im Schritt s an Kette c: Position (c + s) mod n
function sp_autor(int $roomId, int $runde, int $kette, int $schritt, int $n): string {
    $pos = ($kette + $schritt) % $n;
    return (string)sp_q('SELECT discord_id FROM kr_sp_spieler WHERE room_id = ? AND runde = ? AND pos = ?',
        [$roomId, $runde, $pos])->fetchColumn();
}
