<?php
// Version 1.0
// Mehrspieler-Test für die neuen Modi: zwölf Testspieler spielen je eine Runde durch.
// Nur auf einer Testdatenbank ausführen: KS_TEST_DB=1 php tests/multi_player_test.php
// Die Testspieler haben keinen bot_-Präfix, weil die neuen Modi Bots aus den Teilnehmern ausschließen.
declare(strict_types=1);

if (getenv('KS_TEST_DB') !== '1') {
    fwrite(STDERR, "Abbruch: KS_TEST_DB=1 setzen und nur auf einer Testdatenbank ausführen.\n");
    exit(2);
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/modes/schaetz_imposter/sch_lib.php';
require_once dirname(__DIR__) . '/modes/meinungs_imposter/mei_lib.php';
require_once dirname(__DIR__) . '/modes/emoji_erklaerer/emo_lib.php';
require_once dirname(__DIR__) . '/modes/stille_post/sp_lib.php';
require_once dirname(__DIR__) . '/modes/speed_kopie/sk_lib.php';

$spieler = array_map(fn($i) => sprintf('test_%02d', $i), range(1, 12));
$fehler = 0;
$tests = 0;
$raeume = [];

function pruefe(string $name, bool $ok): void {
    global $fehler, $tests;
    $tests++;
    if (!$ok) { $fehler++; echo "FEHLER: $name\n"; }
}

// Legt einen Testraum mit allen zwölf Spielern an
function neuer_raum(string $mode, array $spieler): int {
    global $raeume;
    $code = 'TST' . strtoupper(bin2hex(random_bytes(2)));
    db()->prepare('INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, ?)')->execute([$code, $spieler[0], $mode]);
    $rid = (int)db()->lastInsertId();
    $raeume[] = $rid;
    foreach ($spieler as $id) {
        db()->prepare('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
            VALUES (?, ?, ?, NULL, NULL, NOW())')->execute([$rid, $id, $id]);
    }
    return $rid;
}

// Alle außer dem ersten stimmen für den ersten, der erste für den zweiten
function alle_stimmen(string $tabelle, int $rid, int $runde, array $spieler): void {
    foreach ($spieler as $w) {
        $ziel = $w === $spieler[0] ? $spieler[1] : $spieler[0];
        db()->prepare("INSERT INTO $tabelle (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)")
            ->execute([$rid, $runde, $w, $ziel]);
    }
}

// Schätz-Imposter
sch_schema();
$rid = neuer_raum('schaetz_imposter', $spieler);
sch_q('INSERT IGNORE INTO kr_sch_game (room_id) VALUES (?)', [$rid]);
pruefe('Schätz: Runde startet', sch_neue_runde($rid));
pruefe('Schätz: zwei Imposter bei zwölf Spielern',
    (int)sch_q('SELECT COUNT(*) FROM kr_sch_rollen WHERE room_id = ? AND imposter = 1', [$rid])->fetchColumn() === 2);
sch_q('UPDATE kr_sch_rollen SET zahl = 5 WHERE room_id = ?', [$rid]);
sch_q("UPDATE kr_sch_game SET phase = 'abstimmung' WHERE room_id = ?", [$rid]);
$runde = (int)sch_q('SELECT runde FROM kr_sch_game WHERE room_id = ?', [$rid])->fetchColumn();
alle_stimmen('kr_sch_stimmen', $rid, $runde, $spieler);
sch_auszaehlen($rid);
pruefe('Schätz: Auszählung beendet',
    sch_q('SELECT phase FROM kr_sch_game WHERE room_id = ?', [$rid])->fetchColumn() === 'ende');

// Meinungs-Imposter
mei_schema();
$rid = neuer_raum('meinungs_imposter', $spieler);
mei_q('INSERT IGNORE INTO kr_mei_game (room_id) VALUES (?)', [$rid]);
pruefe('Meinung: Runde startet', mei_neue_runde($rid));
mei_q('UPDATE kr_mei_rollen SET wert = 5 WHERE room_id = ?', [$rid]);
mei_q("UPDATE kr_mei_game SET phase = 'abstimmung' WHERE room_id = ?", [$rid]);
$runde = (int)mei_q('SELECT runde FROM kr_mei_game WHERE room_id = ?', [$rid])->fetchColumn();
alle_stimmen('kr_mei_stimmen', $rid, $runde, $spieler);
mei_auszaehlen($rid);
pruefe('Meinung: Auszählung beendet',
    mei_q('SELECT phase FROM kr_mei_game WHERE room_id = ?', [$rid])->fetchColumn() === 'ende');

// Emoji-Erklärer
emo_schema();
$rid = neuer_raum('emoji_erklaerer', $spieler);
emo_q('INSERT IGNORE INTO kr_emo_game (room_id) VALUES (?)', [$rid]);
pruefe('Emoji: Runde startet', emo_neue_runde($rid));
pruefe('Emoji: zwei Saboteure bei zwölf Spielern',
    (int)emo_q('SELECT COUNT(*) FROM kr_emo_rollen WHERE room_id = ? AND saboteur = 1', [$rid])->fetchColumn() === 2);
$erklaerer = (string)emo_q('SELECT erklaerer FROM kr_emo_game WHERE room_id = ?', [$rid])->fetchColumn();
pruefe('Emoji: Erklärer ist kein Saboteur',
    (int)emo_q('SELECT saboteur FROM kr_emo_rollen WHERE room_id = ? AND discord_id = ?', [$rid, $erklaerer])->fetchColumn() === 0);
emo_q("UPDATE kr_emo_game SET emojis = '🐱', phase = 'raten' WHERE room_id = ?", [$rid]);
$runde = (int)emo_q('SELECT runde FROM kr_emo_game WHERE room_id = ?', [$rid])->fetchColumn();
foreach ($spieler as $w) {
    if ($w === $erklaerer) continue;
    emo_q('INSERT INTO kr_emo_raten (room_id, runde, discord_id, text, richtig) VALUES (?, ?, ?, ?, 0)', [$rid, $runde, $w, 'Test']);
}
emo_q("UPDATE kr_emo_game SET phase = 'abstimmung' WHERE room_id = ?", [$rid]);
alle_stimmen('kr_emo_stimmen', $rid, $runde, $spieler);
emo_auszaehlen($rid);
pruefe('Emoji: Auszählung beendet',
    emo_q('SELECT phase FROM kr_emo_game WHERE room_id = ?', [$rid])->fetchColumn() === 'ende');

// Stille Post: alle zwölf Ketten laufen durch alle zwölf Schritte
sp_schema();
$rid = neuer_raum('stille_post', $spieler);
sp_q('INSERT IGNORE INTO kr_sp_game (room_id) VALUES (?)', [$rid]);
pruefe('Stille Post: Runde startet', sp_neue_runde($rid));
$runde = (int)sp_q('SELECT runde FROM kr_sp_game WHERE room_id = ?', [$rid])->fetchColumn();
$n = count($spieler);
$einmalig = true;
for ($s = 0; $s < $n; $s++) {
    $autoren = [];
    for ($c = 0; $c < $n; $c++) {
        $autor = sp_autor($rid, $runde, $c, $s, $n);
        $autoren[] = $autor;
        sp_q('INSERT INTO kr_sp_eintraege (room_id, runde, kette, schritt, autor, inhalt) VALUES (?, ?, ?, ?, ?, ?)',
            [$rid, $runde, $c, $s, $autor, 'x']);
    }
    if (count(array_unique($autoren)) !== $n) $einmalig = false;
    sp_pruefe($rid);
}
pruefe('Stille Post: in jedem Schritt arbeitet jeder genau einmal', $einmalig);
pruefe('Stille Post: nach allen Schritten ist die Runde beendet',
    sp_q('SELECT phase FROM kr_sp_game WHERE room_id = ?', [$rid])->fetchColumn() === 'ende');

// Speed-Kopie: alle geben ab, danach Abstimmung, danach Auswertung
sk_schema();
$rid = neuer_raum('speed_kopie', $spieler);
sk_q('INSERT IGNORE INTO kr_sk_game (room_id) VALUES (?)', [$rid]);
pruefe('Speed-Kopie: Runde startet', sk_neue_runde($rid));
$runde = (int)sk_q('SELECT runde FROM kr_sk_game WHERE room_id = ?', [$rid])->fetchColumn();
foreach ($spieler as $w) {
    sk_q('INSERT INTO kr_sk_kopien (room_id, runde, discord_id, bild) VALUES (?, ?, ?, ?)',
        [$rid, $runde, $w, 'data:image/png;base64,AAAA']);
}
sk_pruefe($rid);
pruefe('Speed-Kopie: nach allen Abgaben Abstimmung',
    sk_q('SELECT phase FROM kr_sk_game WHERE room_id = ?', [$rid])->fetchColumn() === 'vote');
alle_stimmen('kr_sk_stimmen', $rid, $runde, $spieler);
sk_auszaehlen($rid);
pruefe('Speed-Kopie: Auswertung beendet',
    sk_q('SELECT phase FROM kr_sk_game WHERE room_id = ?', [$rid])->fetchColumn() === 'ende');

// Aufräumen: nur die Testräume und ihre Zeilen
$tabellen = ['kr_sch_game', 'kr_sch_rollen', 'kr_sch_stimmen', 'kr_mei_game', 'kr_mei_rollen', 'kr_mei_stimmen',
    'kr_emo_game', 'kr_emo_rollen', 'kr_emo_raten', 'kr_emo_stimmen', 'kr_sp_game', 'kr_sp_spieler',
    'kr_sp_eintraege', 'kr_sp_einstellung', 'kr_sk_game', 'kr_sk_teilnehmer', 'kr_sk_kopien', 'kr_sk_stimmen',
    'kr_room_players', 'kr_rooms'];
foreach ($raeume as $rid) {
    foreach ($tabellen as $t) {
        $spalte = $t === 'kr_rooms' ? 'id' : 'room_id';
        db()->prepare("DELETE FROM $t WHERE $spalte = ?")->execute([$rid]);
    }
}

echo ($tests - $fehler) . " von $tests Prüfungen bestanden\n";
exit($fehler === 0 ? 0 : 1);
