<?php
// Version 1.1
// Codenames: Tabellen, Wortliste, Spielfeld-Aufbau und Regeln. Ohne Host, jeder wählt sein Team selbst.
// Teams: 'rot' und 'blau'. Der Startteam bekommt 9 Karten, das andere 8. Dazu 7 neutrale und 1 Attentäter.

function cn_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Legt die Tabellen beim ersten Aufruf automatisch an
function cn_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_cn_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'teams',
        runde INT NOT NULL DEFAULT 0,
        start_team VARCHAR(5) NOT NULL DEFAULT 'rot',
        am_zug VARCHAR(5) NOT NULL DEFAULT 'rot',
        zug_phase VARCHAR(8) NOT NULL DEFAULT 'hinweis',
        rest_versuche INT NOT NULL DEFAULT 0,
        hinweis_wort VARCHAR(40) NULL,
        hinweis_zahl INT NULL,
        gewinner VARCHAR(5) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_cn_karten (
        room_id INT NOT NULL,
        pos TINYINT NOT NULL,
        wort VARCHAR(60) NOT NULL,
        farbe VARCHAR(10) NOT NULL,
        aufgedeckt TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, pos)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_cn_spieler (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        team VARCHAR(5) NOT NULL DEFAULT 'keins',
        meister TINYINT(1) NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

// Grundwortliste (erweiterbar über den Fragen-Editor). Ein Wort pro Eintrag, ohne Leerzeichen.
function cn_woerter(): array {
    return [
        'Apfel', 'Auto', 'Bank', 'Berg', 'Blatt', 'Brücke', 'Bube', 'Buch', 'Burg', 'Delfin',
        'Dach', 'Drache', 'Eis', 'Feder', 'Feuer', 'Fisch', 'Flügel', 'Gold', 'Glocke', 'Haus',
        'Hut', 'Insel', 'Kamm', 'Käse', 'Kerze', 'Kopf', 'Krone', 'Leiter', 'Licht', 'Löwe',
        'Mond', 'Maus', 'Nadel', 'Nebel', 'Ring', 'Rose', 'Schiff', 'Schlüssel', 'Schnee', 'Stern',
        'Sturm', 'Tafel', 'Tiger', 'Turm', 'Uhr', 'Vogel', 'Wald', 'Wal', 'Wurzel', 'Zelt',
        'Zucker', 'Zug', 'Kaktus', 'Kuchen', 'Lampe', 'Messer', 'Pilz', 'Pyramide', 'Qualle', 'Rakete',
        'Sonne', 'Spinne', 'Teller', 'Tinte', 'Vulkan', 'Wolke', 'Ziegel', 'Hammer', 'Anker', 'Bohne',
        'Clown', 'Diamant', 'Edelstein', 'Fackel', 'Gürtel', 'Harfe', 'Igel', 'Jacke', 'Karte', 'Lupe',
        'Magnet', 'Nuss', 'Orgel', 'Pinsel', 'Quelle', 'Rübe', 'Sattel', 'Trommel', 'Vase', 'Zange',
        'Affe', 'Ball', 'Bett', 'Brief', 'Drachen', 'Eule', 'Flasche', 'Gabel', 'Honig', 'Kanne',
        'Lineal', 'Mauer', 'Nest', 'Pferd', 'Rock', 'Schere', 'Stuhl', 'Tuch', 'Waage', 'Zauber',
    ];
}

// Baut ein Spielfeld: 25 zufällige Wörter, Farben nach Startteam. $zufall macht den Aufbau testbar.
// Rückgabe: Liste mit ['wort' => ..., 'farbe' => 'rot'|'blau'|'neutral'|'attentat'].
function cn_spielfeld(array $woerter, string $startTeam, ?callable $zufall = null): array {
    $zufall ??= fn(array $a) => $a[array_rand($a)];
    if (count($woerter) < 25) throw new RuntimeException('Zu wenige Wörter für ein Spielfeld');
    shuffle($woerter);
    $auswahl = array_slice($woerter, 0, 25);
    $andere = $startTeam === 'rot' ? 'blau' : 'rot';
    $farben = array_merge(
        array_fill(0, 9, $startTeam),
        array_fill(0, 8, $andere),
        array_fill(0, 7, 'neutral'),
        ['attentat']
    );
    shuffle($farben);
    $feld = [];
    foreach ($auswahl as $i => $wort) $feld[] = ['wort' => $wort, 'farbe' => $farben[$i]];
    return $feld;
}

// Gültiger Hinweis: ein Wort ohne Leerzeichen, nicht auf dem Spielfeld, Zahl von 0 bis 9
function cn_hinweis_gueltig(string $wort, int $zahl, array $feld): bool {
    $wort = trim($wort);
    if ($wort === '' || preg_match('/\s/u', $wort) || mb_strlen($wort) > 40) return false;
    if ($zahl < 0 || $zahl > 9) return false;
    foreach ($feld as $karte) {
        if (mb_strtolower($karte['wort']) === mb_strtolower($wort)) return false;
    }
    return true;
}

// Gewinner nach dem Aufdecken einer Karte durch $zuletztTeam. Wer den Attentäter aufdeckt, verliert.
// Sonst gewinnt, wer als Erster alle eigenen Karten aufgedeckt hat. Null = noch offen.
// $feld hat zusätzlich 'aufgedeckt' => bool je Karte.
function cn_gewinner(array $feld, string $zuletztTeam, string $aufgedeckteFarbe): ?string {
    $andere = $zuletztTeam === 'rot' ? 'blau' : 'rot';
    if ($aufgedeckteFarbe === 'attentat') return $andere;
    foreach (['rot', 'blau'] as $team) {
        $offen = 0;
        foreach ($feld as $karte) {
            if ($karte['farbe'] === $team && empty($karte['aufgedeckt'])) $offen++;
        }
        if ($offen === 0) return $team;
    }
    return null;
}
