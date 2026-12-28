<?php
// Version 1.5
// Schätz-Imposter: Tabellen, Fragenpool und Spiellogik.

function sch_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Legt die Tabellen beim ersten Aufruf automatisch an
function sch_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sch_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'aus',
        runde INT NOT NULL DEFAULT 0,
        frage_idx INT NOT NULL DEFAULT -1,
        gefangen VARCHAR(190) NULL,
        gewinner VARCHAR(12) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sch_rollen (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        imposter TINYINT NOT NULL DEFAULT 0,
        zahl DOUBLE NULL,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sch_stimmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        waehler VARCHAR(190) NOT NULL,
        ziel VARCHAR(190) NOT NULL,
        UNIQUE KEY uq_sch_stimme (room_id, runde, waehler)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Spielvariante: 2 = der Imposter bekommt eine andere Frage als die Crew
    db()->exec("ALTER TABLE kr_sch_game ADD COLUMN IF NOT EXISTS variante TINYINT NOT NULL DEFAULT 1");
    db()->exec("ALTER TABLE kr_sch_game ADD COLUMN IF NOT EXISTS frage2_idx INT NOT NULL DEFAULT -1");
    $fertig = true;
}

// Schätzfragen mit gesicherten Werten (Frage, Lösung, Einheit)
function sch_fragen(): array {
    return [
        ['Höhe des Mount Everest in Metern', 8849, 'm'],
        ['Anzahl der UN-Mitgliedsstaaten', 193, ''],
        ['Anzahl der Knochen im erwachsenen menschlichen Körper', 206, ''],
        ['Anzahl der Zähne eines erwachsenen Menschen', 32, ''],
        ['Anzahl der Bundesländer in Deutschland', 16, ''],
        ['Anzahl der Bundesstaaten der USA', 50, ''],
        ['Anzahl der Spieler einer Fußballmannschaft auf dem Feld', 11, ''],
        ['Länge des Marathons in Kilometern', 42.2, 'km'],
        ['Anzahl der Sekunden in einer Stunde', 3600, ''],
        ['Anzahl der Tage in einem Schaltjahr', 366, ''],
        ['Durchmesser der Erde in Kilometern', 12742, 'km'],
        ['Entfernung Erde–Mond in Kilometern (Durchschnitt)', 384400, 'km'],
        ['Lichtgeschwindigkeit in Kilometern pro Sekunde (gerundet)', 299792, 'km/s'],
        ['Dauer des Hundertjährigen Krieges in Jahren', 116, 'Jahre'],
        ['Anzahl der Wirbel der menschlichen Wirbelsäule', 33, ''],
        ['Höhe des Eiffelturms in Metern (mit Antennen)', 330, 'm'],
        ['Länge des Rheins in Kilometern (ungefähr)', 1230, 'km'],
        ['Anzahl der Planeten im Sonnensystem', 8, ''],
        ['Anzahl der Tasten eines Standardklaviers', 88, ''],
        ['Anzahl der Saiten einer Gitarre', 6, ''],
        ['Anzahl der Herzkammern beim Menschen', 4, ''],
        ['Anzahl der Kontinente', 7, ''],
        ['Anzahl der Ringe im Olympia-Logo', 5, ''],
        ['Anzahl der Sterne auf der Flagge der Europäischen Union', 12, ''],
        ['Anzahl der Mitgliedsstaaten der Europäischen Union', 27, ''],
        ['Anzahl der Spieler einer Basketballmannschaft auf dem Feld', 5, ''],
        ['Anzahl der Felder auf einem Schachbrett', 64, ''],
        ['Anzahl der Figuren pro Spieler bei Schach zu Beginn', 16, ''],
        ['Anzahl der Karten eines Standard-Kartenspiels ohne Joker', 52, ''],
        ['Anzahl der Zeitzonen der Erde (Stunden-Zonen)', 24, ''],
        ['Höhe des Kölner Doms in Metern', 157, 'm'],
        ['Höhe des Burj Khalifa in Metern', 828, 'm'],
        ['Länge der Donau in Kilometern (ungefähr)', 2850, 'km'],
        ['Höhe der Zugspitze in Metern', 2962, 'm'],
        ['Höhe des Matterhorns in Metern', 4478, 'm'],
        ['Anzahl der Muskeln im menschlichen Körper (ungefähr)', 600, ''],
        ['Normale Körpertemperatur des Menschen in Grad Celsius', 37, '°C'],
        ['Gefrierpunkt von Wasser in Grad Fahrenheit', 32, '°F'],
        ['Siedepunkt von Wasser auf Meereshöhe in Grad Celsius', 100, '°C'],
        ['Anzahl der Monate mit 31 Tagen', 7, ''],
        ['Anzahl der Vereine in der Fußball-Bundesliga', 18, ''],
        ['Maximale Länge eines Fußballspielfelds in Metern', 105, 'm'],
        ['Höhe des Berliner Fernsehturms in Metern', 368, 'm'],
        ['Gesamtlänge der Golden Gate Bridge in Metern (mit Zufahrten)', 2737, 'm'],
        ['Höhe der Freiheitsstatue ohne Sockel in Metern', 46, 'm'],
        ['Höhe des Empire State Building mit Antenne in Metern', 443, 'm'],
        ['Durchmesser der Sonne in Kilometern (gerundet)', 1392700, 'km'],
        ['Länge der Elbe in Kilometern', 1094, 'km'],
        ['Höhe der Elbphilharmonie in Metern', 110, 'm'],
        ['Gesamtlänge der Grenzanlagen um West-Berlin in Kilometern', 155, 'km'],
        ['Fläche Deutschlands in Quadratkilometern (Land und Wasser)', 357683, 'km²'],
        ['Höhe des Kilimandscharo in Metern', 5895, 'm'],
        ['Höhe des Fuji in Metern', 3776, 'm'],
        ['Anzahl der Kantone der Schweiz', 26, ''],
        ['Anzahl der Staaten in Afrika', 54, ''],
    ];
}

// Ungefährer Bereich für die Crew: enthält die richtige Zahl, liegt aber nicht mittig.
// Deterministisch pro Raum, Runde und Frage, damit er bei jedem Abruf gleich bleibt.
function sch_bereich(string $roomId, int $runde, int $frageIdx, float $zahl): array {
    $seed = crc32($roomId . ':' . $runde . ':' . $frageIdx);
    $a = ($seed % 1000) / 999;
    $b = (intdiv($seed, 1000) % 1000) / 999;
    $breite = max(2.0, abs($zahl) * 0.3);
    $von = max(0, (int)floor($zahl - $breite * (0.3 + 0.7 * $a)));
    $bis = (int)ceil($zahl + $breite * (0.3 + 0.7 * $b));
    return ['von' => $von, 'bis' => $bis];
}

// Anzahl Imposter: einer bei kleinen Gruppen, zwei ab 10 Spielern
function sch_anzahl(int $n): int {
    return $n >= 10 ? 2 : 1;
}

function sch_spieler(int $roomId): array {
    return sch_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND (discord_id LIKE 'bot\\_%' OR last_seen > NOW() - INTERVAL 10 SECOND)
        ORDER BY username", [$roomId])->fetchAll();
}

// Bots spielen mit: sie schätzen und stimmen zufällig, mit einer Wahrscheinlichkeit pro Aufruf
function sch_bots_tick(int $roomId): void {
    $g = sch_q('SELECT phase, runde, frage_idx, frage2_idx, variante FROM kr_sch_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g) return;
    if ($g['phase'] === 'schaetzen') {
        $loesung = (float)sch_fragen()[(int)$g['frage_idx']][1];
        $loesungImp = (int)$g['variante'] === 2 && (int)$g['frage2_idx'] >= 0
            ? (float)sch_fragen()[(int)$g['frage2_idx']][1] : $loesung;
        foreach (sch_q("SELECT discord_id, imposter FROM kr_sch_rollen WHERE room_id = ? AND zahl IS NULL AND discord_id LIKE 'bot\\_%'", [$roomId])->fetchAll() as $b) {
            if (random_int(1, 3) !== 1) continue;
            $ist = (int)$b['imposter'] === 1;
            $faktor = $ist ? 0.4 + random_int(0, 120) / 100 : 0.9 + random_int(0, 20) / 100;
            $basis = $ist ? $loesungImp : $loesung;
            sch_q('UPDATE kr_sch_rollen SET zahl = ? WHERE room_id = ? AND discord_id = ?', [round($basis * $faktor, 2), $roomId, $b['discord_id']]);
        }
        if ((int)sch_q('SELECT COUNT(*) FROM kr_sch_rollen WHERE room_id = ? AND zahl IS NULL', [$roomId])->fetchColumn() === 0) {
            sch_q("UPDATE kr_sch_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'schaetzen'", [$roomId]);
        }
    } elseif ($g['phase'] === 'abstimmung') {
        $runde = (int)$g['runde'];
        $ids = array_map(fn($r) => (string)$r['discord_id'], sch_q('SELECT discord_id FROM kr_sch_rollen WHERE room_id = ?', [$roomId])->fetchAll());
        $gewaehlt = array_map(fn($r) => (string)$r['waehler'], sch_q('SELECT waehler FROM kr_sch_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll());
        foreach ($ids as $id) {
            if (!str_starts_with($id, 'bot_') || in_array($id, $gewaehlt, true) || random_int(1, 3) !== 1) continue;
            $andere = array_values(array_diff($ids, [$id]));
            if (!$andere) continue;
            $ziel = $andere[random_int(0, count($andere) - 1)];
            sch_q('INSERT INTO kr_sch_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$roomId, $runde, $id, $ziel]);
        }
        $gezaehlt = (int)sch_q('SELECT COUNT(*) FROM kr_sch_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
        if ($gezaehlt >= count($ids)) sch_auszaehlen($roomId);
    }
}

// Neue Runde: Frage für die Crew, Ablenkungsfrage für die Imposter, Rollen
function sch_neue_runde(int $roomId): bool {
    $spieler = sch_spieler($roomId);
    if (count($spieler) < 3) return false;
    $ids = array_map(fn($p) => (string)$p['discord_id'], $spieler);
    shuffle($ids);
    $imposter = array_slice($ids, 0, sch_anzahl(count($ids)));
    $n = count(sch_fragen());
    $frage = random_int(0, $n - 1);
    // Variante 2: der Imposter bekommt eine andere Frage
    $g = sch_q('SELECT variante FROM kr_sch_game WHERE room_id = ?', [$roomId])->fetch();
    $frage2 = -1;
    if ($g && (int)$g['variante'] === 2) {
        do { $frage2 = random_int(0, $n - 1); } while ($frage2 === $frage);
    }
    sch_q('DELETE FROM kr_sch_rollen WHERE room_id = ?', [$roomId]);
    foreach ($ids as $id) {
        sch_q('INSERT INTO kr_sch_rollen (room_id, discord_id, imposter, zahl) VALUES (?, ?, ?, NULL)',
            [$roomId, $id, in_array($id, $imposter, true) ? 1 : 0]);
    }
    sch_q("UPDATE kr_sch_game SET phase = 'schaetzen', runde = runde + 1, frage_idx = ?, frage2_idx = ?, gefangen = NULL, gewinner = NULL WHERE room_id = ?",
        [$frage, $frage2, $roomId]);
    return true;
}

function sch_auszaehlen(int $roomId): void {
    $g = sch_q('SELECT runde FROM kr_sch_game WHERE room_id = ?', [$roomId])->fetch();
    $zaehl = sch_q('SELECT ziel, COUNT(*) AS n FROM kr_sch_stimmen WHERE room_id = ? AND runde = ? GROUP BY ziel ORDER BY n DESC', [$roomId, (int)$g['runde']])->fetchAll();
    $gefangen = null;
    if ($zaehl && (count($zaehl) === 1 || (int)$zaehl[0]['n'] > (int)$zaehl[1]['n'])) $gefangen = (string)$zaehl[0]['ziel'];
    $istImposter = $gefangen !== null && (int)sch_q('SELECT imposter FROM kr_sch_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $gefangen])->fetchColumn() === 1;
    sch_q("UPDATE kr_sch_game SET phase = 'ende', gefangen = ?, gewinner = ? WHERE room_id = ? AND phase = 'abstimmung'",
        [$gefangen, $istImposter ? 'crew' : 'imposter', $roomId]);
}
