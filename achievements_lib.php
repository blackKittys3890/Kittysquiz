<?php
// Version 1.0
// Achievements: einmal verdient, für immer sichtbar im Profil.
// Tabelle kr_achievements (user_key, code, earned_at), siehe SQL unten.

const ACHIEVEMENTS = [
    'blitzfinger'  => ['name' => 'Blitzfinger', 'desc' => 'Eine Frage richtig in unter 1,5 Sekunden beantwortet', 'icon' => '⚡'],
    'gastgeber'    => ['name' => 'Gastgeber', 'desc' => 'Zehn Räume erstellt', 'icon' => '🏠'],
    'nerven'       => ['name' => 'Nerven aus Stahl', 'desc' => 'Ein Duell nach Rückstand in der letzten Frage gedreht', 'icon' => '🧊'],
    'vielseitig'   => ['name' => 'Alleskönner', 'desc' => 'In mindestens fünf verschiedenen Spielmodi gespielt', 'icon' => '🎭'],
    'comeback'     => ['name' => 'Comeback', 'desc' => 'Nach Rückstand gewonnen', 'icon' => '🔥'],
    'nachteule'    => ['name' => 'Nachteule', 'desc' => 'Eine richtige Antwort zwischen 0 und 4 Uhr nachts', 'icon' => '🦉'],
    'frueh'        => ['name' => 'Frühaufsteher', 'desc' => 'Eine richtige Antwort zwischen 5 und 7 Uhr morgens', 'icon' => '🌅'],
];

// Sonder-Badges aus dem Adventskalender (eigene Badges)
const ADVENT_BADGES = [
    'adventsheld' => ['name' => 'Adventsheld', 'icon' => '🎄'],
    'lebkuchen'   => ['name' => 'Lebkuchen-Profi', 'icon' => '🍪'],
    'schneeflocke' => ['name' => 'Schneeflocke', 'icon' => '❄️'],
    'wochenheld'  => ['name' => 'Wochenheld', 'icon' => '🏅'],
];

// Verleiht ein Achievement (nur einmal). Gibt true zurück, wenn es neu verliehen wurde.
function achievement_grant(string $userKey, string $code): bool
{
    if (!isset(ACHIEVEMENTS[$code]) || $userKey === '') return false;
    $st = db()->prepare('INSERT IGNORE INTO kr_achievements (user_key, code) VALUES (?, ?)');
    $st->execute([$userKey, $code]);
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

// SQL (einmalig ausführen):
// CREATE TABLE kr_achievements (
//   user_key VARCHAR(190) NOT NULL,
//   code VARCHAR(40) NOT NULL,
//   earned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
//   PRIMARY KEY (user_key, code)
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
// Version 1.0
