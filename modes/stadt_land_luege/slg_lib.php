<?php
// Version 1.0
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
    $fertig = true;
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
        WHERE room_id = ? AND last_seen > NOW() - INTERVAL 60 SECOND AND discord_id NOT LIKE 'bot\\_%'
        ORDER BY username", [$roomId])->fetchAll();
}

// Neue Runde: Buchstabe, fünf Kategorien, Imposter mit zwei markierten Kategorien
function slg_neue_runde(int $roomId): bool {
    $spieler = slg_spieler($roomId);
    if (count($spieler) < 3) return false;
    $ids = array_map(fn($p) => (string)$p['discord_id'], $spieler);
    shuffle($ids);
    $imposter = array_slice($ids, 0, slg_anzahl(count($ids)));
    $kat = slg_kategorien();
    shuffle($kat);
    $auswahl = array_slice($kat, 0, 5);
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
    $fertig = (int)slg_q('SELECT COUNT(*) FROM kr_slg_rollen r JOIN kr_room_players p ON p.room_id = r.room_id AND p.discord_id = r.discord_id
        WHERE r.room_id = ? AND r.fertig = 1 AND p.last_seen > NOW() - INTERVAL 60 SECOND', [$roomId])->fetchColumn();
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
