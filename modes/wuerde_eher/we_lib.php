<?php
// Version 1.1
// Wer würde eher…?: Tabellen, Fragenpool und Hilfsfunktionen.

function we_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Legt die Tabellen beim ersten Aufruf automatisch an
function we_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_we_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'frage',
        runde INT NOT NULL DEFAULT 0,
        frage_idx INT NOT NULL DEFAULT -1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_we_stimmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        waehler VARCHAR(190) NOT NULL,
        ziel VARCHAR(190) NOT NULL,
        UNIQUE KEY uq_we_stimme (room_id, runde, waehler)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

// Fragenpool: jede Frage endet nach „Wer würde eher …“
function we_fragen(): array {
    return [
        'in der Schule einschlafen?',
        'den Ausflug als Erstes planen?',
        'im Bus die Musik bestimmen?',
        'auf der Klassenfahrt am längsten tanzen?',
        'eine Wette verlieren und dafür alles machen?',
        'in der Jugendherberge die ganze Nacht durchquatschen?',
        'beim Gruppenfoto die Augen zukneifen?',
        'beim Essen in der Mensa den Nachtisch klauen?',
        'am Ende der Fahrt das meiste Geld ausgeben?',
        'am lautesten lachen?',
        'den Sitznachbarn im Bus als Kissen benutzen?',
        'ein Geheimnis ausplaudern?',
        'beim Karaoke ein Lied singen, das niemand kennt?',
        'einen harmlosen Streich im Zimmer nebenan spielen?',
        'vor der ganzen Klasse eine Rede halten?',
        'im Notfall die Gruppe organisieren?',
        'die meisten Fotos machen?',
        'sich im Park verlaufen und trotzdem gut ankommen?',
        'als Erster Heimweh bekommen?',
        'zu spät zum Bus kommen?',
        'die letzten Snacks mit allen teilen?',
        'im Schlafsaal als Letzte einschlafen?',
        'nachts Hunger bekommen und die Vorräte plündern?',
        'ein Bad im kalten See wagen?',
        'beim Stadtrundgang die Führung übernehmen?',
        'den Lehrer mit einem Witz zum Lachen bringen?',
        'bei der Gruppenarbeit alles allein machen?',
        'eine Woche lang nur Nudeln essen?',
        'das Kuscheltier mit auf die Klassenfahrt nehmen?',
        'ihr Handy in der Jugendherberge abgeben?',
        'als Erste ein kleines Abenteuer wagen?',
        'bei einem Quiz eine falsche Antwort mit voller Überzeugung sagen?',
        'in der Pause die Hausaufgaben der anderen abschreiben?',
        'die ganze Gruppe mit guter Laune anstecken?',
        'zuerst aufgeben, wenn es schwer wird?',
        'sich das letzte Stück Pizza nehmen, ohne zu fragen?',
        'am meisten Zeit im Bad verbringen?',
        'eine Nacht lang Wache halten?',
        'den Zimmerschlüssel verlieren?',
        'für die ganze Gruppe einen Spitznamen erfinden?',
        'bei einer Mutprobe mitmachen?',
        'die Klassenfahrt am meisten vermissen, wenn sie vorbei ist?',
        'beim Wandern als Erste umkehren?',
        'eine Ansage im Bus machen, ohne Mikro?',
        'den Wecker absichtlich überhören?',
        'bei einem Schneeballkampf den Gegner umzingeln?',
        'mit dem Lehrer ein Foto für den Klassenchat machen?',
        'die Gruppe mit Spielideen auf Trab halten?',
        'das Gepäck als Letzte einpacken?',
        'den Bus-Wifi-Code erraten, ohne zu fragen?',
        'eine Liste mit allen Snacks der Gruppe führen?',
    ];
}

// Spieler, die gerade aktiv sind (Anwesenheit der letzten 60 Sekunden), Bots immer dabei
function we_spieler(int $roomId): array {
    return we_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND (discord_id LIKE 'bot\\_%' OR last_seen > NOW() - INTERVAL 60 SECOND)
        ORDER BY username", [$roomId])->fetchAll();
}

// Bots sind echte Mitspieler: sie stimmen zufällig ab
function we_ist_bot(string $discordId): bool {
    return str_starts_with($discordId, 'bot_');
}

// Bots stimmen mit einer Wahrscheinlichkeit pro Aufruf ab; alle Stimmen da: automatisch auswerten
function we_bots_tick(int $roomId, array $aktivIds): void {
    $g = we_q('SELECT phase, runde FROM kr_we_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g || $g['phase'] !== 'abstimmung') return;
    $runde = (int)$g['runde'];
    $gewaehlt = array_map(fn($s) => (string)$s['waehler'], we_q('SELECT waehler FROM kr_we_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll());
    foreach ($aktivIds as $id) {
        if (!we_ist_bot($id) || in_array($id, $gewaehlt, true) || random_int(1, 3) !== 1) continue;
        $andere = array_values(array_diff($aktivIds, [$id]));
        if (!$andere) continue;
        $ziel = $andere[random_int(0, count($andere) - 1)];
        we_q('INSERT INTO kr_we_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
              ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$roomId, $runde, $id, $ziel]);
    }
    $abgestimmt = count(array_intersect($aktivIds, array_map(fn($s) => (string)$s['waehler'], we_q('SELECT waehler FROM kr_we_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll())));
    if ($aktivIds && $abgestimmt >= count($aktivIds)) {
        we_q("UPDATE kr_we_game SET phase = 'auswertung' WHERE room_id = ? AND phase = 'abstimmung'", [$roomId]);
    }
}
