<?php
// Version 1.0
// Wochen-Herausforderungen: kleine Ziele pro Kalenderwoche (Montag bis Sonntag, Berliner Zeit).
// Belohnung: ein Wochen-Badge, sobald das Ziel erreicht ist. Fortschritt wird aus den Quiz-Antworten berechnet.
// Braucht die Spalte kr_quiz_answers.created_at (siehe SQL-Datei).

const WEEKLY_CHALLENGES = [
    'schnell25' => [
        'name' => '25 Blitzantworten',
        'desc' => 'Beantworte 25 Fragen richtig in unter 4 Sekunden',
        'ziel' => 25,
        'badge' => 'wochenheld',
        'sql' => 'SELECT COUNT(*) FROM kr_quiz_answers WHERE discord_id = ? AND points > 0 AND ms < 4000 AND created_at >= ?',
    ],
    'quiz10' => [
        'name' => '10 Quiz-Runden',
        'desc' => 'Spiele 10 Quiz-Fragen richtig',
        'ziel' => 10,
        'badge' => 'wochenheld',
        'sql' => 'SELECT COUNT(*) FROM kr_quiz_answers WHERE discord_id = ? AND points > 0 AND created_at >= ?',
    ],
];

// Montag 00:00 der aktuellen Woche (Berliner Zeit)
function weekly_start(): string
{
    $d = new DateTime('monday this week 00:00:00', new DateTimeZone('Europe/Berlin'));
    return $d->format('Y-m-d H:i:s');
}

// Fortschritt aller Ziele für einen Nutzer
function weekly_progress(string $userKey): array
{
    $start = weekly_start();
    $out = [];
    foreach (WEEKLY_CHALLENGES as $code => $c) {
        $st = db()->prepare($c['sql']);
        $st->execute([$userKey, $start]);
        $n = (int)$st->fetchColumn();
        $out[$code] = ['name' => $c['name'], 'desc' => $c['desc'], 'ziel' => $c['ziel'], 'stand' => min($n, $c['ziel']), 'fertig' => $n >= $c['ziel'], 'badge' => $c['badge']];
    }
    return $out;
}

// Vergibt das Wochen-Badge, wenn ein Ziel erreicht ist (einmal pro Woche und Ziel)
function weekly_check(string $userKey): void
{
    $start = weekly_start();
    foreach (WEEKLY_CHALLENGES as $code => $c) {
        $st = db()->prepare($c['sql']);
        $st->execute([$userKey, $start]);
        if ((int)$st->fetchColumn() >= $c['ziel']) {
            $ins = db()->prepare('INSERT IGNORE INTO kr_weekly_done (user_key, challenge, woche) VALUES (?, ?, ?)');
            $ins->execute([$userKey, $code, $start]);
            if ($ins->rowCount() === 1) {
                db()->prepare('INSERT IGNORE INTO kr_user_badges (user_key, badge_code) VALUES (?, ?)')->execute([$userKey, $c['badge']]);
            }
        }
    }
}

// SQL (einmalig ausführen):
// ALTER TABLE kr_quiz_answers ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP;
// CREATE TABLE kr_weekly_done (
//   user_key VARCHAR(190) NOT NULL,
//   challenge VARCHAR(40) NOT NULL,
//   woche DATETIME NOT NULL,
//   PRIMARY KEY (user_key, challenge, woche)
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
// Version 1.0
