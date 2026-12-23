<?php
// Version 1.1
// Stadt, Land, Lüge: Tabellen, Kategorienpool und Spiellogik.

function slg_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Legt die Tabellen beim ersten Aufruf automatisch an
function slg_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slg_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'aus',
        runde INT NOT NULL DEFAULT 0,
        buchstabe CHAR(1) NULL,
        kategorien TEXT NULL,
        ende_ms BIGINT NOT NULL DEFAULT 0,
        gefangen VARCHAR(190) NULL,
        gewinner VARCHAR(12) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slg_rollen (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        imposter TINYINT NOT NULL DEFAULT 0,
        markiert TEXT NULL,
        fertig TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slg_antworten (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        kat_idx TINYINT NOT NULL,
        antwort VARCHAR(60) NOT NULL,
        PRIMARY KEY (room_id, discord_id, kat_idx)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slg_stimmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        waehler VARCHAR(190) NOT NULL,
        ziel VARCHAR(190) NOT NULL,
        UNIQUE KEY uq_slg_stimme (room_id, runde, waehler)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Lostopf: Kategorien, die die Spieler vor dem Start hineinwerfen
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slg_lostopf (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        kategorie VARCHAR(60) NOT NULL,
        PRIMARY KEY (room_id, discord_id, kategorie)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Kategorien aus dem Lostopf, die im aktuellen Spiel schon gezogen wurden
    db()->exec("CREATE TABLE IF NOT EXISTS kr_slg_benutzt (
        room_id INT NOT NULL,
        kategorie VARCHAR(60) NOT NULL,
        PRIMARY KEY (room_id, kategorie)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

// 5 Kategorien für die Runde: aus dem Lostopf, ohne Wiederholung im Spiel
function slg_kategorie_auswahl(int $roomId): array {
    $pool = array_map(fn($r) => (string)$r['kategorie'],
        slg_q('SELECT DISTINCT kategorie FROM kr_slg_lostopf WHERE room_id = ?', [$roomId])->fetchAll());
    if (count($pool) < 5) {
        // Zu wenig im Topf: der Rest wird aus dem Standardpool aufgefüllt
        $rest = array_values(array_diff(slg_kategorien(), $pool));
        shuffle($rest);
        $auswahl = array_merge($pool, array_slice($rest, 0, 5 - count($pool)));
        shuffle($auswahl);
        return $auswahl;
    }
    $benutzt = array_map(fn($r) => (string)$r['kategorie'],
        slg_q('SELECT kategorie FROM kr_slg_benutzt WHERE room_id = ?', [$roomId])->fetchAll());
    $frei = array_values(array_diff($pool, $benutzt));
    if (count($frei) < 5) {
        slg_q('DELETE FROM kr_slg_benutzt WHERE room_id = ?', [$roomId]);
        $frei = $pool;
    }
    shuffle($frei);
    $auswahl = array_slice($frei, 0, 5);
    foreach ($auswahl as $k) slg_q('INSERT IGNORE INTO kr_slg_benutzt (room_id, kategorie) VALUES (?, ?)', [$roomId, $k]);
    return $auswahl;
}

// 60 Kategorien für Stadt, Land, Lüge
function slg_kategorien(): array {
    return ['Stadt', 'Land', 'Fluss', 'Tier', 'Pflanze', 'Beruf', 'Vorname', 'Essen', 'Getränk', 'Automarke',
        'Film', 'Lied', 'Sportart', 'Farbe', 'Möbelstück', 'Kleidungsstück', 'Schulfach', 'Körperteil', 'Gegenstand im Zimmer', 'Musikinstrument',
        'Blume', 'Baum', 'Fahrzeug', 'Insel', 'Gebirge', 'Land in Europa', 'Hauptstadt', 'Kinderspiel', 'Gewässer', 'Stoff',
        'Gewürz', 'Obst', 'Gemüse', 'Vogel', 'Fisch', 'Insekt', 'Sternbild', 'Planet', 'Metall', 'Edelstein',
        'Werkzeug', 'Küchengerät', 'Schmuck', 'Sportgerät', 'Märchenfigur', 'Superheld', 'Festtag', 'Monat', 'Wintersportart', 'Weltmeer',
        'Hobby', 'Haustier', 'Süßigkeit', 'Gebäude', 'Verkehrsmittel', 'Brettspiel'];
}

function slg_buchstaben(): array {
    return str_split('ABCDEFGHIJKLMNOPRSTUVW');
}

// Anzahl Imposter nach Gruppengröße
function slg_anzahl(int $n): int {
    if ($n >= 15) return 2;
    return 1;
}

// Aktive Spieler ohne Bots
function slg_spieler(int $roomId): array {
    return slg_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND (discord_id LIKE 'bot\\_%' OR last_seen > NOW() - INTERVAL 10 SECOND)
        ORDER BY username", [$roomId])->fetchAll();
}

// Kleine Wortliste für Bots, nach Anfangsbuchstabe
function slg_bot_woerter(): array {
    return ['Anna', 'Affe', 'Adler', 'Apfel', 'Ameise', 'Ball', 'Banane', 'Bär', 'Berlin', 'Brot', 'Biene',
        'Chor', 'Clown', 'Computer', 'Dach', 'Delfin', 'Drache', 'Eule', 'Elefant', 'Eis', 'Esel', 'Fisch', 'Fuchs', 'Fahrrad',
        'Garten', 'Gitarre', 'Giraffe', 'Hund', 'Hut', 'Haus', 'Igel', 'Insel', 'Jacke', 'Jogurt', 'Katze', 'Kuchen', 'Kino',
        'Lampe', 'Löwe', 'Lied', 'Maus', 'Mond', 'Milch', 'Nudel', 'Nase', 'Ofen', 'Orange', 'Papagei', 'Pizza', 'Pinsel',
        'Rose', 'Regen', 'Ritter', 'Sofa', 'Sonne', 'Schal', 'Tiger', 'Tisch', 'Tomate', 'Uhr', 'Ufer', 'Vogel', 'Vulkan',
        'Wolke', 'Wald', 'Zebra', 'Zug'];
}

// Bots spielen mit: sie schreiben Antworten, melden sich fertig und stimmen zufällig ab
function slg_bots_tick(int $roomId): void {
    $g = slg_q('SELECT phase, runde, buchstabe, kategorien FROM kr_slg_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g) return;
    if ($g['phase'] === 'schreiben') {
        $buchstabe = (string)$g['buchstabe'];
        $woerter = array_values(array_filter(slg_bot_woerter(), fn($w) => mb_strtoupper(mb_substr($w, 0, 1, 'UTF-8'), 'UTF-8') === $buchstabe));
        foreach (slg_q("SELECT discord_id FROM kr_slg_rollen WHERE room_id = ? AND fertig = 0 AND discord_id LIKE 'bot\\_%'", [$roomId])->fetchAll() as $b) {
            if (random_int(1, 2) !== 1) continue;
            if ($woerter) {
                for ($idx = 0; $idx < 5; $idx++) {
                    slg_q('INSERT IGNORE INTO kr_slg_antworten (room_id, discord_id, kat_idx, antwort) VALUES (?, ?, ?, ?)',
                        [$roomId, (string)$b['discord_id'], $idx, $woerter[random_int(0, count($woerter) - 1)]]);
                }
            }
            slg_q('UPDATE kr_slg_rollen SET fertig = 1 WHERE room_id = ? AND discord_id = ?', [$roomId, (string)$b['discord_id']]);
            slg_q("UPDATE kr_slg_game SET ende_ms = FLOOR(UNIX_TIMESTAMP(NOW(3)) * 1000) + 15000 WHERE room_id = ? AND phase = 'schreiben' AND ende_ms = 0", [$roomId]);
        }
        slg_pruefe($roomId);
    } elseif ($g['phase'] === 'abstimmung') {
        $runde = (int)$g['runde'];
        $ids = array_map(fn($p) => (string)$p['discord_id'], slg_spieler($roomId));
        $gewaehlt = array_map(fn($s) => (string)$s['waehler'], slg_q('SELECT waehler FROM kr_slg_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll());
        foreach ($ids as $id) {
            if (!str_starts_with($id, 'bot_') || in_array($id, $gewaehlt, true) || random_int(1, 3) !== 1) continue;
            $andere = array_values(array_diff($ids, [$id]));
            if (!$andere) continue;
            $ziel = $andere[random_int(0, count($andere) - 1)];
            slg_q('INSERT INTO kr_slg_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$roomId, $runde, $id, $ziel]);
        }
        $gezaehlt = (int)slg_q('SELECT COUNT(DISTINCT waehler) FROM kr_slg_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
        if ($ids && $gezaehlt >= count($ids)) slg_auszaehlen($roomId);
    }
}

// Neue Runde: Buchstabe, fünf Kategorien, Imposter mit zwei markierten Kategorien
function slg_neue_runde(int $roomId): bool {
    $spieler = slg_spieler($roomId);
    if (count($spieler) < 3) return false;
    $ids = array_map(fn($p) => (string)$p['discord_id'], $spieler);
    shuffle($ids);
    $imposter = array_slice($ids, 0, slg_anzahl(count($ids)));
    // Ein neues Spiel beginnt: Die Kategorien aus dem Topf sind wieder frei
    if (slg_q('SELECT phase FROM kr_slg_game WHERE room_id = ?', [$roomId])->fetchColumn() === 'aus') {
        slg_q('DELETE FROM kr_slg_benutzt WHERE room_id = ?', [$roomId]);
    }
    $auswahl = slg_kategorie_auswahl($roomId);
    $buchstaben = slg_buchstaben();
    $buchstabe = $buchstaben[random_int(0, count($buchstaben) - 1)];
    slg_q('DELETE FROM kr_slg_rollen WHERE room_id = ?', [$roomId]);
    slg_q('DELETE FROM kr_slg_antworten WHERE room_id = ?', [$roomId]);
    foreach ($ids as $id) {
        $ist = in_array($id, $imposter, true);
        $markiert = $ist ? [0, 1, 2, 3, 4] : [];
        if ($ist) { shuffle($markiert); $markiert = array_slice($markiert, 0, 2); sort($markiert); }
        slg_q('INSERT INTO kr_slg_rollen (room_id, discord_id, imposter, markiert, fertig) VALUES (?, ?, ?, ?, 0)',
            [$roomId, $id, $ist ? 1 : 0, json_encode($markiert)]);
    }
    slg_q("UPDATE kr_slg_game SET phase = 'schreiben', runde = runde + 1, buchstabe = ?, kategorien = ?, ende_ms = 0, gefangen = NULL, gewinner = NULL WHERE room_id = ?",
        [$buchstabe, json_encode($auswahl), $roomId]);
    return true;
}

// Zeitgesteuerte Übergänge: Countdown abgelaufen oder alle fertig
function slg_pruefe(int $roomId): void {
    $g = slg_q('SELECT phase, ende_ms FROM kr_slg_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g || $g['phase'] !== 'schreiben') return;
    $jetzt = (int)slg_q('SELECT FLOOR(UNIX_TIMESTAMP(NOW(3)) * 1000)')->fetchColumn();
    $aktiv = count(slg_spieler($roomId));
    $fertig = (int)slg_q("SELECT COUNT(*) FROM kr_slg_rollen r JOIN kr_room_players p ON p.room_id = r.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = r.discord_id COLLATE utf8mb4_unicode_ci
        WHERE r.room_id = ? AND r.fertig = 1 AND (r.discord_id LIKE 'bot\\_%' OR p.last_seen > NOW() - INTERVAL 10 SECOND)", [$roomId])->fetchColumn();
    if (($aktiv > 0 && $fertig >= $aktiv) || ((int)$g['ende_ms'] > 0 && $jetzt > (int)$g['ende_ms'])) {
        slg_q("UPDATE kr_slg_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'schreiben'", [$roomId]);
    }
}

// Die Abstimmung auszählen: eindeutig meistgewählt ist gefangen
function slg_auszaehlen(int $roomId): void {
    $g = slg_q('SELECT runde FROM kr_slg_game WHERE room_id = ?', [$roomId])->fetch();
    $zaehl = slg_q('SELECT ziel, COUNT(*) AS n FROM kr_slg_stimmen WHERE room_id = ? AND runde = ? GROUP BY ziel ORDER BY n DESC', [$roomId, (int)$g['runde']])->fetchAll();
    $gefangen = null;
    if ($zaehl && (count($zaehl) === 1 || (int)$zaehl[0]['n'] > (int)$zaehl[1]['n'])) $gefangen = (string)$zaehl[0]['ziel'];
    $istImposter = $gefangen !== null && (int)slg_q('SELECT imposter FROM kr_slg_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $gefangen])->fetchColumn() === 1;
    $gewinner = $istImposter ? 'crew' : 'imposter';
    slg_q("UPDATE kr_slg_game SET phase = 'ende', gefangen = ?, gewinner = ? WHERE room_id = ? AND phase = 'abstimmung'", [$gefangen, $gewinner, $roomId]);
}
