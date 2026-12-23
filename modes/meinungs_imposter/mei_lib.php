<?php
// Version 1.2
// Meinungs-Imposter: Tabellen, Fragenpool und Spiellogik. Skala 1 bis 10.

function mei_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function mei_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_mei_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'aus',
        runde INT NOT NULL DEFAULT 0,
        frage_idx INT NOT NULL DEFAULT -1,
        gefangen VARCHAR(190) NULL,
        gewinner VARCHAR(12) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_mei_rollen (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        imposter TINYINT NOT NULL DEFAULT 0,
        wert INT NULL,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_mei_stimmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        waehler VARCHAR(190) NOT NULL,
        ziel VARCHAR(190) NOT NULL,
        UNIQUE KEY uq_mei_stimme (room_id, runde, waehler)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Spieler, die in einem laufenden Spiel als Unschuldige gefangen wurden
    db()->exec("CREATE TABLE IF NOT EXISTS kr_mei_raus (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

// Fragen mit Crew-Haltung: [Frage, Haltung der Crew als Wort, Wert auf der Skala 1-10]
function mei_fragen(): array {
    return [
        ['Wie gut schmeckt Pizza mit Ananas?', 'eher gut', 7],
        ['Wie sehr magst du Montage?', 'eher wenig', 2],
        ['Wie wichtig ist dir Pünktlichkeit?', 'sehr wichtig', 9],
        ['Wie spannend findest du Mathe?', 'kaum spannend', 3],
        ['Wie gern gehst du ins Kino?', 'ziemlich gern', 7],
        ['Wie gut ist Kaffee ohne Zucker?', 'gut, aber herb', 6],
        ['Wie wichtig sind dir soziale Medien?', 'eher unwichtig', 3],
        ['Wie gern fährst du Achterbahn?', 'sehr gern', 9],
        ['Wie gut findest du Sommer im Vergleich zu Winter?', 'deutlich besser', 9],
        ['Wie sehr magst du Gurken?', 'neutral', 5],
        ['Wie gern würdest du auf eine Insel ziehen?', 'eher nicht', 3],
        ['Wie wichtig ist dir Schlaf?', 'sehr wichtig', 9],
        ['Wie gut sind Hausaufgaben?', 'eher schlecht', 2],
        ['Wie gern kochst du selbst?', 'ziemlich gern', 7],
        ['Wie gut ist Schokolade mit Chili?', 'überraschend gut', 6],
        ['Wie gern hörst du Hörbücher?', 'eher selten', 3],
        ['Wie gern machst du Sport?', 'mittelmäßig', 5],
        ['Wie gut sind Hausschuhe im Klassenzimmer?', 'sehr angenehm', 8],
        ['Wie wichtig sind dir Freundschaften?', 'die wichtigste Sache', 10],
        ['Wie gern gehst du früh ins Bett?', 'gar nicht', 1],
        ['Wie gut ist Regen für die Stimmung?', 'eher schlecht', 3],
        ['Wie gern gehst du shoppen?', 'mittelmäßig', 5],
        ['Wie gut schmeckt Eis im Winter?', 'auch gut', 7],
        ['Wie wichtig ist dir Musik beim Lernen?', 'eher wichtig', 7],
        ['Wie gern spielst du Brettspiele?', 'sehr gern', 9],
        ['Wie gut sind Hausaufgaben am Wochenende?', 'gar nicht gut', 1],
        ['Wie gern fährst du mit dem Zug?', 'eher gern', 6],
        ['Wie gern verreist du?', 'sehr gern', 9],
        ['Wie gut ist Fernsehen unter der Woche?', 'eher wenig gut', 3],
        ['Wie gern übernimmst du Verantwortung?', 'eher ungern', 3],
        ['Wie gut sind Partys im Klassenzimmer?', 'sehr gut', 9],
        ['Wie gern gehst du wandern?', 'ziemlich gern', 7],
        ['Wie gut ist Tee ohne Milch?', 'okay', 5],
        ['Wie wichtig sind dir gute Noten?', 'mittelmäßig wichtig', 5],
        ['Wie gern zeichnest du?', 'eher nicht', 2],
        ['Wie gut sind Tiere als Haustiere?', 'sehr gut', 10],
        ['Wie gern redest du vor der Klasse?', 'gar nicht', 1],
        ['Wie gut ist Pizza zum Frühstück?', 'eher schlecht', 2],
        ['Wie gern gehst du ins Schwimmbad?', 'sehr gern', 9],
        ['Wie gut schmeckt Eis mit Erdbeere?', 'sehr gut', 9],
        ['Wie gern lernst du am frühen Morgen?', 'eher ungern', 3],
        ['Wie wichtig ist dir Ehrlichkeit?', 'sehr wichtig', 10],
        ['Wie gut ist Sushi?', 'sehr gut', 9],
        ['Wie gern gehst du zum Zahnarzt?', 'gar nicht gern', 1],
        ['Wie gut sind Gruppenarbeiten?', 'eher gemischt', 5],
        ['Wie gern tanzt du?', 'ziemlich gern', 7],
        ['Wie gut ist Grünkohl?', 'eher schlecht', 2],
        ['Wie wichtig ist dir Umweltschutz?', 'sehr wichtig', 9],
        ['Wie gern schaust du Serien am Stück?', 'sehr gern', 9],
        ['Wie gut schmeckt Ketchup zu Pommes?', 'unbedingt', 10],
        ['Wie gern wanderst du in der Freizeit?', 'eher nicht', 3],
        ['Wie gut sind Klassenausflüge?', 'super', 9],
        ['Wie wichtig ist dir Ordnung am Schreibtisch?', 'mittelmäßig', 5],
        ['Wie gern gehst du in die Bibliothek?', 'ziemlich gern', 7],
        ['Wie gut ist Regen am Wochenende?', 'eher schlecht', 2],
        ['Wie gern hörst du Podcasts?', 'mittelmäßig', 5],
        ['Wie gut sind Freunde als Teamkollegen?', 'sehr gut', 8],
        ['Wie gern spielst du Fußball?', 'sehr gern', 9],
        ['Wie gut ist Müsli zum Abendessen?', 'eher schlecht', 3],
        ['Wie wichtig ist dir Mut?', 'sehr wichtig', 8],
        ['Wie gern schreibst du Briefe?', 'selten', 2],
        ['Wie wichtig ist Sonnenschutz im Sommer?', 'unverzichtbar', 10],
        ['Wie gern verbringst du Zeit draußen?', 'sehr gern', 9],
        ['Wie gut ist Pilzsuppe?', 'eher nicht lecker', 3],
        ['Wie gern kochst du mit Freunden zusammen?', 'sehr gern', 9],
        ['Wie wichtig ist dir Pünktlichkeit bei Verabredungen?', 'wichtig', 8],
        ['Wie gern gehst du früh am Morgen joggen?', 'gar nicht', 1],
        ['Wie gut schmeckt Schwarztee?', 'okay', 5],
        ['Wie gern sammelst du Dinge?', 'ziemlich gern', 7],
        ['Wie gut sind Hörspiele?', 'gut', 7],
        ['Wie gern malst du mit Wasserfarben?', 'eher selten', 3],
        ['Wie gut ist Kürbissuppe?', 'sehr lecker', 9],
        ['Wie gern fährst du Fahrrad?', 'sehr gern', 9],
        ['Wie wichtig ist dir Musik im Alltag?', 'sehr wichtig', 9],
        ['Wie gern gehst du auf Konzerte?', 'ziemlich gern', 8],
        ['Wie gut sind Wochenendausflüge?', 'toll', 9],
        ['Wie gern spielst du Karten?', 'mittelmäßig', 5],
        ['Wie gut ist Vanilleeis?', 'klassisch gut', 8],
        ['Wie gern rätselst du?', 'sehr gern', 9],
        ['Wie wichtig ist dir ein ruhiger Schlafplatz?', 'sehr wichtig', 9],
        ['Wie gern trägst du Hüte?', 'selten', 2],
        ['Wie gut ist Rosenkohl?', 'eher schlecht', 2],
        ['Wie gern gehst du auf den Wochenmarkt?', 'gern', 7],
        ['Wie gut sind Ferienlager?', 'super', 10],
        ['Wie gern hilfst du anderen bei Hausaufgaben?', 'gern', 8],
        ['Wie gut schmeckt Pfefferminztee?', 'lecker', 8],
        ['Wie gern gehst du ins Museum?', 'eher ungern', 4],
        ['Wie gern fotografierst du?', 'ziemlich gern', 7],
        ['Wie gut ist frisches Brot vom Bäcker?', 'unschlagbar', 10],
        ['Wie gern schwimmst du im See?', 'sehr gern', 9],
        ['Wie gut sind Zeltnächte?', 'eher kalt und unbequem', 4],
        ['Wie gern gehst du früh schlafen?', 'eher ungern', 3],
        ['Wie wichtig ist dir Humor?', 'unverzichtbar', 10],
        ['Wie gern lernst du Sprachen?', 'ziemlich gern', 7],
        ['Wie gut sind Abschlussfeiern?', 'sehr schön', 9],
        ['Wie gern probierst du neue Gerichte?', 'sehr gern', 9],
        ['Wie gut ist Spinat?', 'mittelmäßig', 4],
        ['Wie gern gehst du auf Flohmärkte?', 'gern', 7],
        ['Wie gut sind Gesellschaftsspiele mit vielen Leuten?', 'super', 9],
        ['Wie gern übernimmst du die Playlist auf Partys?', 'sehr gern', 9],
        ['Wie wichtig ist dir eine ruhige Wohnung?', 'wichtig', 7],
        ['Wie gern gehst du in den Zoo?', 'sehr gern', 9],
    ];
}

function mei_anzahl(int $n): int {
    return $n >= 10 ? 2 : 1;
}

function mei_spieler(int $roomId): array {
    return mei_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND (discord_id LIKE 'bot\\_%' OR last_seen > NOW() - INTERVAL 10 SECOND)
        ORDER BY username", [$roomId])->fetchAll();
}

// Bots spielen mit: sie bewerten und stimmen zufällig, mit einer Wahrscheinlichkeit pro Aufruf
function mei_bots_tick(int $roomId): void {
    $g = mei_q('SELECT phase, runde, frage_idx FROM kr_mei_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g) return;
    if ($g['phase'] === 'bewerten') {
        $wertFrage = (int)mei_fragen()[(int)$g['frage_idx']][2];
        foreach (mei_q("SELECT discord_id, imposter FROM kr_mei_rollen WHERE room_id = ? AND wert IS NULL AND discord_id LIKE 'bot\\_%'", [$roomId])->fetchAll() as $b) {
            if (random_int(1, 3) !== 1) continue;
            $wert = (int)$b['imposter'] === 1
                ? random_int(1, 10)
                : max(1, min(10, $wertFrage + random_int(-1, 1)));
            mei_q('UPDATE kr_mei_rollen SET wert = ? WHERE room_id = ? AND discord_id = ?', [$wert, $roomId, $b['discord_id']]);
        }
        if ((int)mei_q('SELECT COUNT(*) FROM kr_mei_rollen WHERE room_id = ? AND wert IS NULL', [$roomId])->fetchColumn() === 0) {
            mei_q("UPDATE kr_mei_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'bewerten'", [$roomId]);
        }
    } elseif ($g['phase'] === 'abstimmung') {
        $runde = (int)$g['runde'];
        $ids = array_map(fn($r) => (string)$r['discord_id'], mei_q('SELECT discord_id FROM kr_mei_rollen WHERE room_id = ?', [$roomId])->fetchAll());
        $gewaehlt = array_map(fn($r) => (string)$r['waehler'], mei_q('SELECT waehler FROM kr_mei_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll());
        foreach ($ids as $id) {
            if (!str_starts_with($id, 'bot_') || in_array($id, $gewaehlt, true) || random_int(1, 3) !== 1) continue;
            $andere = array_values(array_diff($ids, [$id]));
            if (!$andere) continue;
            $ziel = $andere[random_int(0, count($andere) - 1)];
            mei_q('INSERT INTO kr_mei_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$roomId, $runde, $id, $ziel]);
        }
        $gezaehlt = (int)mei_q('SELECT COUNT(*) FROM kr_mei_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
        if ($gezaehlt >= count($ids)) mei_auszaehlen($roomId);
    }
}

function mei_neue_runde(int $roomId): bool {
    // Ein neues Spiel beginnt nur, wenn das vorherige Spiel beendet war
    $vorher = mei_q('SELECT gewinner FROM kr_mei_game WHERE room_id = ?', [$roomId])->fetchColumn();
    if ($vorher !== 'weiter') mei_q('DELETE FROM kr_mei_raus WHERE room_id = ?', [$roomId]);
    $raus = array_map(fn($r) => (string)$r['discord_id'],
        mei_q('SELECT discord_id FROM kr_mei_raus WHERE room_id = ?', [$roomId])->fetchAll());
    $spieler = array_values(array_filter(mei_spieler($roomId), fn($p) => !in_array((string)$p['discord_id'], $raus, true)));
    if (count($spieler) < 3) return false;
    $ids = array_map(fn($p) => (string)$p['discord_id'], $spieler);
    shuffle($ids);
    $imposter = array_slice($ids, 0, mei_anzahl(count($ids)));
    $frage = random_int(0, count(mei_fragen()) - 1);
    mei_q('DELETE FROM kr_mei_rollen WHERE room_id = ?', [$roomId]);
    foreach ($ids as $id) {
        mei_q('INSERT INTO kr_mei_rollen (room_id, discord_id, imposter, wert) VALUES (?, ?, ?, NULL)',
            [$roomId, $id, in_array($id, $imposter, true) ? 1 : 0]);
    }
    mei_q("UPDATE kr_mei_game SET phase = 'bewerten', runde = runde + 1, frage_idx = ?, gefangen = NULL, gewinner = NULL WHERE room_id = ?",
        [$frage, $roomId]);
    return true;
}

function mei_auszaehlen(int $roomId): void {
    $runde = (int)mei_q('SELECT runde FROM kr_mei_game WHERE room_id = ?', [$roomId])->fetchColumn();
    $zaehl = mei_q('SELECT ziel, COUNT(*) AS n FROM kr_mei_stimmen WHERE room_id = ? AND runde = ? GROUP BY ziel ORDER BY n DESC',
        [$roomId, $runde])->fetchAll();
    $gefangen = null;
    if ($zaehl && (count($zaehl) === 1 || (int)$zaehl[0]['n'] > (int)$zaehl[1]['n'])) $gefangen = (string)$zaehl[0]['ziel'];
    $istImposter = $gefangen !== null
        && (int)mei_q('SELECT imposter FROM kr_mei_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $gefangen])->fetchColumn() === 1;
    $gewinner = 'imposter';
    if ($istImposter) {
        $gewinner = 'crew';
    } elseif ($gefangen !== null) {
        // Unschuldiger gefangen: er scheidet aus, das Spiel geht weiter
        mei_q('INSERT IGNORE INTO kr_mei_raus (room_id, discord_id) VALUES (?, ?)', [$roomId, $gefangen]);
        $uebrig = (int)mei_q('SELECT COUNT(*) FROM kr_mei_rollen WHERE room_id = ? AND discord_id NOT IN
            (SELECT discord_id FROM kr_mei_raus WHERE room_id = ?)', [$roomId, $roomId])->fetchColumn();
        // Nur noch Imposter und ein Unschuldiger: der Imposter gewinnt
        $gewinner = $uebrig <= 2 ? 'imposter' : 'weiter';
    }
    mei_q("UPDATE kr_mei_game SET phase = 'ende', gefangen = ?, gewinner = ? WHERE room_id = ? AND phase = 'abstimmung'",
        [$gefangen, $gewinner, $roomId]);
}
