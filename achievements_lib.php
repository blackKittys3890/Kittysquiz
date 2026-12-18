<?php
require_once __DIR__ . '/coins_lib.php';
// Version 1.1
// Achievements: einmal verdient, für immer sichtbar im Profil.
// Tabelle kr_achievements (user_key, code, earned_at), siehe SQL unten.

const ACHIEVEMENTS = [
    'blitzfinger'  => ['name' => 'Blitzfinger', 'desc' => 'Eine Frage richtig in unter 1,5 Sekunden beantwortet', 'icon' => '⚡'],
    'gastgeber'    => ['name' => 'Gastgeber', 'desc' => 'Zehn Räume erstellt', 'icon' => '🏠'],
    'nerven'       => ['name' => 'Nerven aus Stahl', 'desc' => 'Fünf richtige Antworten in Folge in einem Raum', 'icon' => '🧊'],
    'teamkapitaen' => ['name' => 'Teamkapitän', 'desc' => 'Als Gastgeber einen Raum mit mindestens drei Teilnehmern gespielt', 'icon' => '👑'],
    'architekt'    => ['name' => 'Architekt', 'desc' => 'Fünf eigene Fragen-Kategorien angelegt', 'icon' => '🏛️'],
    'contentcreator' => ['name' => 'Content Creator', 'desc' => 'Fünfzig eigene Fragen angelegt', 'icon' => '🎬'],
    'vielseitig'   => ['name' => 'Alleskönner', 'desc' => 'In mindestens fünf verschiedenen Spielmodi gespielt', 'icon' => '🎭'],
    'comeback'     => ['name' => 'Comeback', 'desc' => 'Nach Rückstand gewonnen', 'icon' => '🔥'],
    'nachteule'    => ['name' => 'Nachteule', 'desc' => 'Eine richtige Antwort zwischen 0 und 4 Uhr nachts', 'icon' => '🦉'],
    'frueh'        => ['name' => 'Frühaufsteher', 'desc' => 'Eine richtige Antwort zwischen 5 und 7 Uhr morgens', 'icon' => '🌅'],
    // Adventskalender
    'tuerchen24'   => ['name' => 'Alle 24 Türchen', 'desc' => 'Alle Türchen im Adventskalender geöffnet', 'icon' => '🎄'],
    // Tägliche Spiele und Solo
    'wordle_sieg'    => ['name' => 'Wortmeister', 'desc' => 'Das tägliche Wordle gelöst', 'icon' => '🔤'],
    'wordle_schnell' => ['name' => 'Volltreffer', 'desc' => 'Wordle in nur zwei Versuchen gelöst', 'icon' => '🏹'],
    'mathe_perfekt'  => ['name' => 'Rechenkönig', 'desc' => 'Alle fünf täglichen Mathe-Aufgaben richtig', 'icon' => '🧮'],
    'doppelt_gut'    => ['name' => 'Doppelt gut', 'desc' => 'Am selben Tag Wordle gelöst und Mathe mit 10 Punkten', 'icon' => '🌟'],
    'kette_zehn'     => ['name' => 'Kettenreaktion', 'desc' => 'Zehn Wörter in der Wörterkette geschafft', 'icon' => '🔗'],
    'zahl_drei'      => ['name' => 'Gedankenleser', 'desc' => 'Beim Zahlenraten in höchstens drei Versuchen erraten', 'icon' => '🔮'],
    'reaktion_flink' => ['name' => 'Blitzreflex', 'desc' => 'Reaktionstest mit einem Durchschnitt unter 250 ms', 'icon' => '💨'],
    'merk_meister'   => ['name' => 'Gedächtniskünstler', 'desc' => 'Im Merkspiel acht Felder in Folge gemerkt', 'icon' => '🧠'],
    // Mit mehreren am Gerät
    'vier_sieg'    => ['name' => 'Vierer-Reihe', 'desc' => 'Vier gewinnt am Gerät gewonnen', 'icon' => '🔴'],
    'schach_matt'  => ['name' => 'Schachmatt', 'desc' => 'Eine Partie Schach am Gerät gewonnen', 'icon' => '♞'],
    'schiffe_sieg' => ['name' => 'Admiral', 'desc' => 'Alle gegnerischen Schiffe versenkt', 'icon' => '⚓'],
    'galgen_sieg'  => ['name' => 'Wortretter', 'desc' => 'Beim Galgenmännchen das Wort gerettet', 'icon' => '🔠'],
    'feuer_sieg'   => ['name' => 'Brandsicher', 'desc' => 'Beim Feuer-Ball als Letzte oder Letzter übrig geblieben', 'icon' => '🧯'],
    'memory_paare' => ['name' => 'Paarkönig', 'desc' => 'Beim Memory acht Paare am Gerät gefunden', 'icon' => '🃏'],
    'wer_errat'    => ['name' => 'Tierkenner', 'desc' => 'Bei Wer ist es? das Tier der anderen erraten', 'icon' => '🐾'],
    'serie_3'      => ['name' => 'Dranbleiber', 'desc' => 'Drei Tage in Folge eingeloggt', 'icon' => '📅'],
    'serie_7'      => ['name' => 'Wochenkitty', 'desc' => 'Sieben Tage in Folge eingeloggt', 'icon' => '🔥'],
    'serie_30'     => ['name' => 'Monatskitty', 'desc' => '30 Tage in Folge eingeloggt', 'icon' => '🏆'],
];

// Sonder-Badges aus dem Adventskalender (eigene Badges)
const ADVENT_BADGES = [
    'adventsheld' => ['name' => 'Adventsheld', 'icon' => '🎄'],
    'lebkuchen'   => ['name' => 'Lebkuchen-Profi', 'icon' => '🍪'],
    'schneeflocke' => ['name' => 'Schneeflocke', 'icon' => '❄️'],
    'wochenheld'  => ['name' => 'Wochenheld', 'icon' => '🏅'],
    'schaetz'     => ['name' => 'Schätzkünstler', 'desc' => 'Zehn richtige Einschätzungen in Folge bei Höher oder tiefer', 'icon' => '🎯'],
];

// Verleiht ein Achievement (nur einmal). Gibt true zurück, wenn es neu verliehen wurde.
function achievement_grant(string $userKey, string $code): bool
{
    if (!isset(ACHIEVEMENTS[$code]) || $userKey === '') return false;
    $st = db()->prepare('INSERT IGNORE INTO kr_achievements (user_key, code) VALUES (?, ?)');
    $st->execute([$userKey, $code]);
    if ($st->rowCount() === 1) {
        // Einmalige Coin-Belohnung für jedes neue Erfolgs-Abzeichen
        coins_buchen($userKey, 25, 'erfolg', 'erfolg:' . $code . ':' . $userKey);
    }
    return $st->rowCount() === 1;
}

// Alle verdienten Achievements eines Nutzers (Code => Datum)
function achievements_of(string $userKey): array
{
    $st = db()->prepare('SELECT code, earned_at FROM kr_achievements WHERE user_key = ? ORDER BY earned_at');
    $st->execute([$userKey]);
    $out = [];
    foreach ($st->fetchAll() as $r) $out[$r['code']] = $r['earned_at'];
    return $out;
}

// Schnelle Antwort: richtig und unter 1,5 Sekunden
function achievement_check_answer(string $userKey, bool $richtig, int $ms): void
{
    if ($richtig && $ms > 0 && $ms < 1500) achievement_grant($userKey, 'blitzfinger');
}

// Uhrzeit: Nachteule und Frühaufsteher (Berliner Zeit)
function achievement_check_time(string $userKey, bool $richtig): void
{
    if (!$richtig) return;
    $h = (int)(new DateTime('now', new DateTimeZone('Europe/Berlin')))->format('G');
    if ($h < 5) achievement_grant($userKey, 'nachteule');
    elseif ($h < 8) achievement_grant($userKey, 'frueh');
}

// Gastgeber: zehn Räume erstellt
function achievement_check_rooms(string $userKey): void
{
    $st = db()->prepare('SELECT COUNT(*) FROM kr_rooms WHERE host_id = ?');
    $st->execute([$userKey]);
    if ((int)$st->fetchColumn() >= 10) achievement_grant($userKey, 'gastgeber');
}

// Alleskönner: in fünf verschiedenen Modi gespielt (Quiz-Daten, weitere Modi folgen)
function achievement_check_modes(string $userKey): void
{
    $st = db()->prepare('SELECT COUNT(DISTINCT r.mode) FROM kr_quiz_answers a JOIN kr_rooms r ON r.id = a.room_id WHERE a.discord_id = ?');
    $st->execute([$userKey]);
    if ((int)$st->fetchColumn() >= 5) achievement_grant($userKey, 'vielseitig');
}

// Tägliche Spiele: Wordle, Mathe und die Kombination beider am selben Tag (Berliner Datum)
function achievement_check_daily(string $userKey): void
{
    try {
        $datum = (new DateTime('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
        $st = db()->prepare('SELECT spiel, punkte, fertig FROM kr_daily_spiele WHERE discord_id = ? AND datum = ?');
        $st->execute([$userKey, $datum]);
        $zeilen = [];
        foreach ($st->fetchAll() as $r) $zeilen[$r['spiel']] = $r;
    } catch (Throwable $e) {
        return;
    }
    $wordle = $zeilen['wordle'] ?? null;
    $mathe = $zeilen['mathe'] ?? null;
    $wordleGeloest = $wordle && (int)$wordle['fertig'] === 1 && (int)$wordle['punkte'] > 0;
    $matheVoll = $mathe && (int)$mathe['fertig'] === 1 && (int)$mathe['punkte'] === 10;
    if ($wordleGeloest) achievement_grant($userKey, 'wordle_sieg');
    if ($wordleGeloest && (int)$wordle['punkte'] === 5) achievement_grant($userKey, 'wordle_schnell');
    if ($matheVoll) achievement_grant($userKey, 'mathe_perfekt');
    if ($wordleGeloest && $matheVoll) achievement_grant($userKey, 'doppelt_gut');
}

// SQL (einmalig ausführen):
// CREATE TABLE kr_achievements (
//   user_key VARCHAR(190) NOT NULL,
//   code VARCHAR(40) NOT NULL,
//   earned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
//   PRIMARY KEY (user_key, code)
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
// Version 1.0

// Nerven aus Stahl: fünf richtige Antworten in Folge in einem Raum (Gäste werden vorher ausgeschlossen)
function achievement_check_streak(string $userKey, int $rid): void
{
    $st = db()->prepare('SELECT points FROM kr_quiz_answers WHERE room_id = ? AND discord_id = ? ORDER BY qno');
    $st->execute([$rid, $userKey]);
    $lauf = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $p) {
        $lauf = ((int)$p > 0) ? $lauf + 1 : 0;
        if ($lauf >= 5) { achievement_grant($userKey, 'nerven'); return; }
    }
}

// Achievements, die aus dem Datenbestand berechnet werden (beim Öffnen der Erfolge-Seite geprüft)
function achievement_check_lazy(string $userKey): void
{
    $st = db()->prepare('SELECT COUNT(*) FROM kr_categories WHERE owner_id = ?');
    $st->execute([$userKey]);
    if ((int)$st->fetchColumn() >= 5) achievement_grant($userKey, 'architekt');

    $st = db()->prepare('SELECT COUNT(*) FROM kr_questions q JOIN kr_categories c ON c.id = q.category_id WHERE c.owner_id = ?');
    $st->execute([$userKey]);
    if ((int)$st->fetchColumn() >= 50) achievement_grant($userKey, 'contentcreator');

    $st = db()->prepare('SELECT COUNT(*) FROM kr_rooms r JOIN (SELECT room_id, COUNT(*) AS c FROM kr_room_players GROUP BY room_id) p ON p.room_id = r.id WHERE r.host_id = ? AND p.c >= 3');
    $st->execute([$userKey]);
    if ((int)$st->fetchColumn() >= 1) achievement_grant($userKey, 'teamkapitaen');
}
// Advent-Belohnungen: Badge-Codes eines Nutzers, Titel und Profil-Rahmen
function user_badge_codes(string $userKey): array
{
    try {
        $st = db()->prepare('SELECT badge_code FROM kr_user_badges WHERE user_key = ?');
        $st->execute([$userKey]);
        return array_column($st->fetchAll(), 'badge_code');
    } catch (Throwable $e) {
        return [];
    }
}

// Profildesigns aus dem Adventskalender (Rahmen um das Profilbild)
const ADVENT_DESIGNS = [
    'gold'          => ['name' => 'Goldrahmen'],
    'eis'           => ['name' => 'Eisrahmen'],
    'wald'          => ['name' => 'Waldrahmen'],
    'feuer'         => ['name' => 'Feuerrahmen'],
    'sternenhimmel' => ['name' => 'Sternenhimmel'],
    'eigener_titel' => ['name' => 'Eigener Titel'],
    'krone'         => ['name' => 'Krone (alle 24 Türchen)'],
];

// Lobby-Hintergründe aus dem Adventskalender (werden über die Designs gespeichert)
const ADVENT_LOBBY_BGS = [
    'bg_schneenacht' => ['name' => 'Schneenacht'],
    'bg_lebkuchen'   => ['name' => 'Lebkuchenstube'],
    'bg_nacht'       => ['name' => 'Sternennacht'],
    'bg_tannen'      => ['name' => 'Tannenwald'],
    'bg_schneefall'  => ['name' => 'Schneefall'],
    'bg_kerzen'      => ['name' => 'Kerzenschein'],
    'bg_sternschnuppe' => ['name' => 'Sternschnuppen'],
    'bg_lichterkette' => ['name' => 'Lichterkette'],
];

// Namensfarben aus dem Adventskalender (färben den Namen in der Lobby)
const ADVENT_NAMENSFARBEN = [
    'farbe_gold' => ['name' => 'Goldener Name', 'color' => '#f5c542'],
    'farbe_pink' => ['name' => 'Pinker Name',   'color' => '#ff6b8a'],
    'farbe_mint' => ['name' => 'Mintiger Name', 'color' => '#3ddbc4'],
    'farbe_lila' => ['name' => 'Lila Name',     'color' => '#b58cff'],
];

// Profildesign-Codes eines Nutzers
function user_designs(string $userKey): array
{
    try {
        $st = db()->prepare('SELECT design FROM kr_profil_design WHERE user_key = ?');
        $st->execute([$userKey]);
        return array_column($st->fetchAll(), 'design');
    } catch (Throwable $e) {
        return [];
    }
}

// Eigener Titel (vom Nutzer selbst eingetragen), sonst null
function user_titel(string $userKey): ?string
{
    try {
        $st = db()->prepare('SELECT titel FROM kr_user_titel WHERE user_key = ?');
        $st->execute([$userKey]);
        $t = $st->fetchColumn();
        return ($t === false || $t === '') ? null : (string)$t;
    } catch (Throwable $e) {
        return null;
    }
}

// Titel unter dem Namen (eigener Titel, sonst höchster Advent-Titel), sonst null
function advent_titel(string $userKey): ?string
{
    $eigen = user_titel($userKey);
    if ($eigen !== null) return $eigen;
    $c = user_badge_codes($userKey);
    if (in_array('adventsheld', $c, true)) return 'Adventsheld';
    if (in_array('lebkuchen', $c, true)) return 'Lebkuchen-Profi';
    return null;
}

// Festlicher Rahmen um das Profilbild (Schneeflocken-Abzeichen)
function advent_rahmen(string $userKey): bool
{
    return in_array('schneeflocke', user_badge_codes($userKey), true);
}
// Freigeschaltete Kosmetik je Kategorie: Code => Anzeigename
function kosmetik_optionen(string $userKey): array
{
    $own = user_designs($userKey);
    $rahmen = [];
    foreach ($own as $c) {
        if ($c !== 'eigener_titel' && isset(ADVENT_DESIGNS[$c])) $rahmen[$c] = ADVENT_DESIGNS[$c]['name'];
    }
    if (in_array('schneeflocke', user_badge_codes($userKey), true)) $rahmen['schneeflocke'] = 'Schneeflocken-Rahmen';
    $hintergrund = [];
    $farbe = [];
    foreach ($own as $c) {
        if (isset(ADVENT_LOBBY_BGS[$c])) $hintergrund[$c] = ADVENT_LOBBY_BGS[$c]['name'];
        if (isset(ADVENT_NAMENSFARBEN[$c])) $farbe[$c] = ADVENT_NAMENSFARBEN[$c]['name'];
    }
    return ['rahmen' => $rahmen, 'hintergrund' => $hintergrund, 'farbe' => $farbe];
}

// Aktive Kosmetik: gewählt oder (ohne Wahl) der erste freigeschaltete, '' bei „Keiner“ => null
function kosmetik_aktiv(string $userKey): array
{
    $opt = kosmetik_optionen($userKey);
    $sel = [];
    try {
        $st = db()->prepare('SELECT rahmen, hintergrund, farbe FROM kr_profil_auswahl WHERE user_key = ?');
        $st->execute([$userKey]);
        $sel = $st->fetch() ?: [];
    } catch (Throwable $e) {
        $sel = [];
    }
    $out = [];
    foreach (['rahmen', 'hintergrund', 'farbe'] as $kat) {
        $wahl = $sel[$kat] ?? null;
        if ($wahl === '') { $out[$kat] = null; continue; }
        $liste = array_keys($opt[$kat]);
        $out[$kat] = ($wahl !== null && in_array($wahl, $liste, true)) ? $wahl : ($liste[0] ?? null);
    }
    return $out;
}
// Version 1.10

// Tagesbonus: zählt die Tage in Folge (Berliner Kalendertag), ein Eintrag pro Tag.
// Bei 3, 7 und 30 Tagen gibt es ein Abzeichen. Mehrere Aufrufe am selben Tag ändern nichts.
function tagesbonus_einloesen(string $userKey): void
{
    if ($userKey === '') return;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS kr_tagesbonus (user_key VARCHAR(64) NOT NULL PRIMARY KEY, letzter_tag DATE NOT NULL, serie INT NOT NULL DEFAULT 1) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $heute = new DateTime('today', new DateTimeZone('Europe/Berlin'));
        $heuteStr = $heute->format('Y-m-d');
        $st = db()->prepare('SELECT letzter_tag, serie FROM kr_tagesbonus WHERE user_key = ?');
        $st->execute([$userKey]);
        $zeile = $st->fetch();
        if ($zeile && $zeile['letzter_tag'] === $heuteStr) return;
        $serie = 1;
        if ($zeile) {
            $gestern = (clone $heute)->modify('-1 day')->format('Y-m-d');
            $serie = ($zeile['letzter_tag'] === $gestern) ? ((int)$zeile['serie'] + 1) : 1;
        }
        db()->prepare('INSERT INTO kr_tagesbonus (user_key, letzter_tag, serie) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE letzter_tag = VALUES(letzter_tag), serie = VALUES(serie)')
            ->execute([$userKey, $heuteStr, $serie]);
        coins_buchen($userKey, $serie >= 7 ? 30 : 10, 'tagesbonus', 'tag:' . $heuteStr . ':' . $userKey);
        if ($serie >= 3) achievement_grant($userKey, 'serie_3');
        if ($serie >= 7) achievement_grant($userKey, 'serie_7');
        if ($serie >= 30) achievement_grant($userKey, 'serie_30');
    } catch (Throwable $e) {
        // Tagesbonus ist optional: Fehler dürfen die Seite nicht stoppen
    }
}
