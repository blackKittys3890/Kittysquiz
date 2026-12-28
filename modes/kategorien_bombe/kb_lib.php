<?php
// Version 1.1
// Kategorien-Bombe (Tick Tack Bumm): Tabellen, Kategorienpool, Bombenlogik.

function kb_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Legt die Tabellen beim ersten Aufruf automatisch an
function kb_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_kb_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'aus',
        halter VARCHAR(190) NULL,
        kategorie VARCHAR(160) NULL,
        buchstabe CHAR(1) NULL,
        ende_ms BIGINT NOT NULL DEFAULT 0,
        ruhe_ms BIGINT NOT NULL DEFAULT 0,
        runde INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("ALTER TABLE kr_kb_game ADD COLUMN IF NOT EXISTS uebergabe VARCHAR(10) NOT NULL DEFAULT 'spieler'");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_kb_punkte (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        minus INT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

// Serverzeit in Millisekunden (Datenbankuhr, damit alle Geräte dieselbe Zeit sehen)
function kb_now_ms(): int {
    return (int)kb_q('SELECT FLOOR(UNIX_TIMESTAMP(NOW(3)) * 1000)')->fetchColumn();
}

// 150 Kategorien. Pro Runde kommt zusätzlich ein zufälliger Buchstabe dazu.
function kb_kategorien(): array {
    return [
        'Tiere', 'Säugetiere', 'Vögel', 'Fische', 'Insekten', 'Haustiere', 'Meerestiere', 'Reptilien', 'Waldtiere', 'Afrikanische Tiere',
        'Städte in Deutschland', 'Länder Europas', 'Länder Asiens', 'Länder Afrikas', 'Hauptstädte', 'Flüsse', 'Seen', 'Berge', 'Inseln', 'Städte weltweit',
        'Berufe', 'Berufe mit Uniform', 'Schulfächer', 'Schulsachen', 'Lehrerberufe', 'Studienfächer', 'Sportarten', 'Wintersport', 'Wassersport', 'Ballsportarten',
        'Obst', 'Gemüse', 'Gewürze', 'Käsesorten', 'Brotsorten', 'Süßigkeiten', 'Nudelsorten', 'Getränke', 'Cocktails', 'Pizzabeläge',
        'Automarken', 'Fahrzeuge', 'Flugzeuge', 'Schiffe', 'Züge', 'Fahrräder', 'Verkehrsmittel', 'Straßenschilder', 'Autoteile', 'Motorräder',
        'Filme', 'Animationsfilme', 'Serien', 'Zeichentrickfiguren', 'Superhelden', 'Disney-Figuren', 'Filmtiere', 'Videospiele', 'Brettspiele', 'Kartenspiele',
        'Musikinstrumente', 'Bands', 'Popsongs', 'Rapper', 'Musikgenres', 'Opern', 'Tänze', 'Musicals', 'Radiosender', 'Podcasts',
        'Bücher', 'Märchen', 'Fabeltiere', 'Dichter', 'Erfinder', 'Entdecker', 'Philosophen', 'Könige', 'Päpste', 'Präsidenten',
        'Kleidungsstücke', 'Schuhe', 'Hüte', 'Schmuck', 'Accessoires', 'Frisuren', 'Stoffe', 'Muster', 'Farben', 'Stoffarten',
        'Möbel', 'Küchengeräte', 'Haushaltsgeräte', 'Werkzeuge', 'Badezimmer', 'Gartengeräte', 'Schlafzimmer', 'Lampen', 'Teppiche', 'Blumen',
        'Bäume', 'Pilze', 'Gräser', 'Kakteen', 'Edelsteine', 'Metalle', 'Chemische Elemente', 'Planeten', 'Sternbilder', 'Himmelskörper',
        'Wetterphänomene', 'Gesteine', 'Jahreszeiten', 'Monate', 'Wochentage', 'Feiertage', 'Feste', 'Sportveranstaltungen', 'Olympische Disziplinen', 'Turngeräte',
        'Körperteile', 'Knochen', 'Organe', 'Krankheiten', 'Medikamente', 'Berufe im Krankenhaus', 'Sinnesorgane', 'Zähne', 'Muskeln', 'Blutgruppen',
        'Programmiersprachen', 'Apps', 'Internetseiten', 'Smartphone-Marken', 'Betriebssysteme', 'Social-Media-Dienste', 'Computerteile', 'Tastenkürzel', 'Emojis', 'Games-Konsolen',
        'Fußballvereine', 'Fußballspieler', 'Nationalmannschaften', 'Formel-1-Teams', 'Tennisspieler', 'Olympia-Städte', 'Stadien', 'Basketball-Teams', 'Eishockey-Teams', 'Boxer',
        'Automobilbauer', 'Getränkemarken', 'Süßwarenmarken', 'Supermarktketten', 'Modemarken', 'Sportmarken', 'Restaurantketten', 'Fast-Food-Gerichte', 'Autos mit Tieren im Namen', 'Parfums',
        'Gebäude', 'Burgen', 'Kirchen', 'Museen', 'Weltwunder', 'Brücken', 'Wolkenkratzer', 'Parks', 'Zoos', 'Freizeitparks',
        'Kinderspiele', 'Partyspiele', 'Gesellschaftsspiele', 'Fangspiele', 'Lernmethoden', 'Hobbys', 'Sammelobjekte', 'Spielzeug', 'Puppen', 'Kuscheltiere',
        'Kosmetik', 'Duftstoffe', 'Hautpflege', 'Haarprodukte', 'Schminke', 'Sonnenschutz', 'Waschmittel', 'Putzmittel', 'Reinigungsgeräte', 'Verpackungen',
    ];
}

// Zufälliger aktiver Spieler (ohne Bots), optional ohne den bisherigen Halter
function kb_zufaellig_halter(int $roomId, ?string $ausser): ?string {
    $spieler = kb_q("SELECT discord_id FROM kr_room_players WHERE room_id = ? AND last_seen > NOW() - INTERVAL 10 SECOND
                     AND discord_id NOT LIKE 'bot\\_%'", [$roomId])->fetchAll();
    $ids = array_map(fn($r) => (string)$r['discord_id'], $spieler);
    if ($ausser !== null && count($ids) > 1) $ids = array_values(array_filter($ids, fn($id) => $id !== $ausser));
    if (!$ids) return null;
    return $ids[random_int(0, count($ids) - 1)];
}

// Neue Bombe: zufälliger Halter, Kategorie, Buchstabe und Zeit (15 bis 45 Sekunden)
function kb_neue_bombe(int $roomId, ?string $ausser, ?string $ziel = null): bool {
    $halter = $ziel ?? kb_zufaellig_halter($roomId, $ausser);
    if ($halter === null) return false;
    $kat = kb_kategorien();
    $buchstaben = str_split('ABCDEFGHIJKLMNOPRSTUVWZ');
    $dauer = random_int(15, 45) * 1000;
    kb_q("UPDATE kr_kb_game SET phase = 'laeuft', halter = ?, kategorie = ?, buchstabe = ?,
          ende_ms = FLOOR(UNIX_TIMESTAMP(NOW(3)) * 1000) + ?, ruhe_ms = 0, runde = runde + 1 WHERE room_id = ?",
        [$halter, $kat[random_int(0, count($kat) - 1)], $buchstaben[random_int(0, count($buchstaben) - 1)], $dauer, $roomId]);
    return true;
}

// Zeit prüfen: Bombe abgelaufen = Explosion, nach kurzer Pause startet die nächste Bombe
function kb_pruefe(int $roomId): void {
    $g = kb_q('SELECT phase, halter, ende_ms, ruhe_ms, uebergabe FROM kr_kb_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g) return;
    $jetzt = kb_now_ms();
    if ($g['phase'] === 'laeuft' && $jetzt > (int)$g['ende_ms']) {
        $u = kb_q("UPDATE kr_kb_game SET phase = 'explodiert', ruhe_ms = ? WHERE room_id = ? AND phase = 'laeuft'", [$jetzt + 4000, $roomId]);
        if ($u->rowCount() === 1) {
            kb_q('INSERT INTO kr_kb_punkte (room_id, discord_id, minus) VALUES (?, ?, 1)
                  ON DUPLICATE KEY UPDATE minus = minus + 1', [$roomId, $g['halter']]);
        }
    } elseif ($g['phase'] === 'explodiert' && $jetzt > (int)$g['ruhe_ms']) {
        if ($g['uebergabe'] === 'host') {
            kb_q("UPDATE kr_kb_game SET phase = 'wartet', halter = NULL WHERE room_id = ? AND phase = 'explodiert'", [$roomId]);
            return;
        }
        kb_neue_bombe($roomId, (string)$g['halter']);
    }
}

function kb_spieler_name(int $roomId, ?string $id): string {
    if ($id === null) return 'Spieler';
    $n = kb_q('SELECT username FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $id])->fetchColumn();
    return $n ?: 'Spieler';
}
