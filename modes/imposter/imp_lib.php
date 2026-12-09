<?php
// Version 1.0
// Imposter-Wortspiel: Tabellen, Wortliste und Spiellogik.

function imp_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Legt die Tabellen beim ersten Aufruf automatisch an
function imp_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_imp_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'aus',
        runde INT NOT NULL DEFAULT 0,
        kategorie VARCHAR(60) NULL,
        wort VARCHAR(60) NULL,
        reihenfolge TEXT NULL,
        gefangen VARCHAR(190) NULL,
        tipp VARCHAR(60) NULL,
        gewinner VARCHAR(12) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_imp_rollen (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        imposter TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_imp_stimmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        waehler VARCHAR(190) NOT NULL,
        ziel VARCHAR(190) NOT NULL,
        UNIQUE KEY uq_imp_stimme (room_id, runde, waehler)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

// Wortliste: 10 Kategorien mit je 25 Begriffen (250 insgesamt)
function imp_woerter(): array {
    return [
        'Schule & Klassenfahrt' => ['Klassenbuch', 'Pausenhof', 'Rucksack', 'Jugendherberge', 'Stundenplan', 'Hausaufgabe', 'Klassenarbeit', 'Zeugnis', 'Taschenrechner', 'Radiergummi',
            'Schulbus', 'Mensa', 'Klassenlehrer', 'Schließfach', 'Wandertag', 'Nachhilfe', 'Schulhof', 'Lernkarte', 'Turnbeutel', 'Pausenbrot',
            'Schulglocke', 'Kreidetafel', 'Projektwoche', 'Gruppenarbeit', 'Schlafsaal'],
        'Tiere' => ['Elefant', 'Pinguin', 'Eichhörnchen', 'Krokodil', 'Giraffe', 'Delfin', 'Schildkröte', 'Papagei', 'Igel', 'Kamel',
            'Oktopus', 'Hirsch', 'Wolf', 'Bienenkönigin', 'Flamingo', 'Faultier', 'Biber', 'Leopard', 'Seepferdchen', 'Maulwurf',
            'Hummel', 'Waschbär', 'Esel', 'Koala', 'Otter'],
        'Essen & Trinken' => ['Spaghetti', 'Pizza', 'Schokoladenkuchen', 'Bratwurst', 'Pfannkuchen', 'Kartoffelsalat', 'Milchshake', 'Apfelstrudel', 'Döner', 'Muffin',
            'Croissant', 'Lasagne', 'Gulasch', 'Brezel', 'Eistee', 'Frühstücksei', 'Currywurst', 'Lebkuchen', 'Chili', 'Sushi',
            'Waffel', 'Hummus', 'Nudelsalat', 'Gummibärchen', 'Kakao'],
        'Orte' => ['Bahnhof', 'Freibad', 'Zoo', 'Bibliothek', 'Flughafen', 'Museum', 'Schwimmhalle', 'Kirche', 'Supermarkt', 'Leuchtturm',
            'Campingplatz', 'Bergspitze', 'Wochenmarkt', 'Kino', 'Stadion', 'Krankenhaus', 'Feuerwehr', 'Tankstelle', 'Schloss', 'Hafen',
            'Spielplatz', 'Eisdiele', 'Wald', 'Friedhof', 'Konzerthalle'],
        'Berufe' => ['Bäcker', 'Feuerwehrmann', 'Zahnarzt', 'Lokführer', 'Pilot', 'Friseur', 'Polizist', 'Bauer', 'Tierarzt', 'Gärtner',
            'Koch', 'Schreiner', 'Astronaut', 'Hebamme', 'Dachdecker', 'Richter', 'Kellner', 'Förster', 'Zauberer', 'Clown',
            'Programmierer', 'Maurer', 'Bademeister', 'Schornsteinfeger', 'Taxifahrer'],
        'Sport' => ['Fußball', 'Basketball', 'Tennis', 'Schwimmen', 'Turnen', 'Eishockey', 'Badminton', 'Skifahren', 'Boxen', 'Reiten',
            'Surfen', 'Bogenschießen', 'Handball', 'Rugby', 'Golf', 'Ringen', 'Kegeln', 'Klettern', 'Radrennen', 'Volleyball',
            'Hockey', 'Tischtennis', 'Trampolin', 'Judo', 'Rudern'],
        'Filme & Serien' => ['Titanic', 'Harry Potter', 'Shrek', 'Star Wars', 'Der König der Löwen', 'Findet Nemo', 'Die Simpsons', 'Matrix', 'Der Hobbit', 'Toy Story',
            'Die Eiskönigin', 'Jurassic Park', 'Ice Age', 'Herr der Ringe', 'Spongebob', 'Der Zauberer von Oz', 'Pippi Langstrumpf', 'Die Schatzinsel', 'Der Pate', 'Avatar',
            'Ghostbusters', 'Rocky', 'Gladiator', 'Mulan', 'Kung Fu Panda'],
        'Alltag' => ['Zahnbürste', 'Regenschirm', 'Wecker', 'Kopfhörer', 'Handtuch', 'Schlüsselbund', 'Geldbeutel', 'Kaffeemaschine', 'Staubsauger', 'Waschmaschine',
            'Sonnenbrille', 'Haarbürste', 'Kühlschrank', 'Klebeband', 'Schere', 'Taschenlampe', 'Brille', 'Gummistiefel', 'Bügeleisen', 'Briefkasten',
            'Thermoskanne', 'Gießkanne', 'Spiegel', 'Zollstock', 'Fernseher'],
        'Natur' => ['Gewitter', 'Regenbogen', 'Vulkan', 'Gletscher', 'Wasserfall', 'Nebel', 'Schneesturm', 'Höhle', 'Sonnenblume', 'Eisberg',
            'Ameisenhaufen', 'Moos', 'Tsunami', 'Sanddüne', 'Mondfinsternis', 'Korallenriff', 'Dschungel', 'Tornado', 'Mangrove', 'Pilzwald',
            'Bergsee', 'Tropfstein', 'Lawine', 'Wüstenoase', 'Frühlingswiese'],
        'Technik & Digitales' => ['Smartphone', 'Laptop', 'Drohne', 'Roboter', 'Kamera', 'Bluetooth-Lautsprecher', 'Fitnessarmband', 'Tablet', 'Spielekonsole', 'Glühbirne',
            'Fahrstuhl', 'Solarpanel', 'Mikrowelle', 'Navigationsgerät', 'Taschenrechner', 'Batterie', 'Kabelsalat', 'Router', 'Beamer', 'Smartwatch',
            'Dampfmaschine', 'Heißluftballon', 'Segelboot', 'Seilbahn', 'Fernglas'],
    ];
}

// Alle Wörter als flache Liste mit Kategorie
function imp_alle(): array {
    $out = [];
    foreach (imp_woerter() as $kat => $liste) {
        foreach ($liste as $w) $out[] = ['kategorie' => $kat, 'wort' => $w];
    }
    return $out;
}

// Anzahl Imposter nach Gruppengröße
function imp_anzahl(int $n): int {
    if ($n >= 15) return 3;
    if ($n >= 10) return 2;
    return 1;
}

// Vergleich mit Tippfehler-Toleranz: Umlaute und Groß/Klein werden egal, kleine Abweichungen auch
function imp_norm(string $s): string {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = strtr($s, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 's', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a']);
    return preg_replace('/[^a-z0-9]/', '', $s) ?? '';
}

function imp_treffer(string $tipp, string $wort): bool {
    $a = imp_norm($tipp);
    $b = imp_norm($wort);
    if ($a === '' || $b === '') return false;
    if ($a === $b) return true;
    $toleranz = max(1, intdiv(strlen($b), 3));
    return levenshtein($a, $b) <= $toleranz;
}

// Aktive Spieler (ohne Bots)
function imp_spieler(int $roomId): array {
    return imp_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND last_seen > NOW() - INTERVAL 60 SECOND AND discord_id NOT LIKE 'bot\\_%'
        ORDER BY username", [$roomId])->fetchAll();
}

// Neue Runde: Wort, Rollen und Sprecher-Reihenfolge
function imp_neue_runde(int $roomId): bool {
    $spieler = imp_spieler($roomId);
    if (count($spieler) < 3) return false;
    $alle = imp_alle();
    $wahl = $alle[random_int(0, count($alle) - 1)];
    $ids = array_map(fn($p) => (string)$p['discord_id'], $spieler);
    shuffle($ids);
    $anzahl = imp_anzahl(count($ids));
    $imposter = array_slice($ids, 0, $anzahl);
    imp_q('DELETE FROM kr_imp_rollen WHERE room_id = ?', [$roomId]);
    foreach ($ids as $id) {
        imp_q('INSERT INTO kr_imp_rollen (room_id, discord_id, imposter) VALUES (?, ?, ?)', [$roomId, $id, in_array($id, $imposter, true) ? 1 : 0]);
    }
    $reihenfolge = $ids;
    shuffle($reihenfolge);
    imp_q("UPDATE kr_imp_game SET phase = 'rolle', runde = runde + 1, kategorie = ?, wort = ?, reihenfolge = ?,
           gefangen = NULL, tipp = NULL, gewinner = NULL WHERE room_id = ?",
        [$wahl['kategorie'], $wahl['wort'], json_encode($reihenfolge), $roomId]);
    return true;
}

// Stimmen auszählen: Der eindeutig meistgewählte Spieler wird gefangen
function imp_auszaehlen(int $roomId): void {
    $g = imp_q('SELECT runde FROM kr_imp_game WHERE room_id = ?', [$roomId])->fetch();
    $zaehl = imp_q('SELECT ziel, COUNT(*) AS n FROM kr_imp_stimmen WHERE room_id = ? AND runde = ? GROUP BY ziel ORDER BY n DESC', [$roomId, (int)$g['runde']])->fetchAll();
    $gefangen = null;
    if ($zaehl && (count($zaehl) === 1 || (int)$zaehl[0]['n'] > (int)$zaehl[1]['n'])) {
        $gefangen = (string)$zaehl[0]['ziel'];
    }
    $istImposter = $gefangen !== null && (int)imp_q('SELECT imposter FROM kr_imp_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $gefangen])->fetchColumn() === 1;
    if ($gefangen !== null && $istImposter) {
        // Der gefangene Imposter darf noch einmal raten
        imp_q("UPDATE kr_imp_game SET phase = 'tipp', gefangen = ? WHERE room_id = ?", [$gefangen, $roomId]);
    } else {
        // Nicht erwischt oder niemand gefangen: die Imposter gewinnen
        imp_q("UPDATE kr_imp_game SET phase = 'ende', gefangen = ?, gewinner = 'imposter' WHERE room_id = ?", [$gefangen, $roomId]);
    }
}

// Auflösung nach dem Tipp des gefangenen Imposters
function imp_tipp_auswerten(int $roomId, string $tipp): void {
    $g = imp_q('SELECT wort FROM kr_imp_game WHERE room_id = ?', [$roomId])->fetch();
    $richtig = imp_treffer($tipp, (string)$g['wort']);
    imp_q("UPDATE kr_imp_game SET phase = 'ende', tipp = ?, gewinner = ? WHERE room_id = ?",
        [mb_substr($tipp, 0, 60, 'UTF-8'), $richtig ? 'imposter' : 'crew', $roomId]);
}
