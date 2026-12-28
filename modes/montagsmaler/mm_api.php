<?php
// Version 1.6
// Montagsmaler: Schnittstelle für Status, Teams, Runden, Striche und Rateversuche.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once dirname(__DIR__) . '/host_settings_lib.php';
require_once dirname(__DIR__, 2) . '/api_keys_lib.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once dirname(__DIR__, 2) . '/rate_lib.php';
require_once __DIR__ . '/mm_lib.php';

header('Content-Type: application/json; charset=utf-8');

function mm_fail(int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function mm_ok(array $d = []): void {
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) mm_fail(403, 'login');
$me = (string)$user['id'];
$meName = (string)($user['name'] ?? ($user['username'] ?? ''));

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = mm_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) mm_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);

$mitglied = mm_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$isHost && !$mitglied) mm_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');
$schreibend = $aktion !== 'state';
if ($schreibend && $_SERVER['REQUEST_METHOD'] !== 'POST') mm_fail(405, 'post');

// Anwesenheit bei jedem Abruf auffrischen
mm_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);

// Zeit abgelaufen: Runde endet von selbst
$spiel = mm_game($roomId);
if ($spiel['phase'] === 'malen' && !empty($spiel['ende_am']) && strtotime($spiel['ende_am']) <= time()) {
    mm_runde_ende($roomId);
}
$spiel = mm_game($roomId);
$runde = (int)$spiel['runde'];
$phase = (string)$spiel['phase'];
$maler = $spiel['maler_id'] ?? null;
$wort = (string)($spiel['wort'] ?? '');

if ($aktion === 'bots_add') {
    if (!$isHost || !dev_mode_on()) mm_fail(403, 'dev_only');
    if (!in_array($phase, ['lobby', 'auswertung'], true)) mm_fail(409, 'running');
    $teams = mm_q('SELECT id FROM kr_teams WHERE room_id = ? ORDER BY sort, id', [$roomId])->fetchAll(PDO::FETCH_COLUMN);
    if (count($teams) < 2) mm_fail(409, 'teams_zu_wenig');
    $nr = (int)mm_q("SELECT COUNT(*) FROM kr_room_players WHERE room_id = ? AND LEFT(discord_id, 4) = 'bot_'", [$roomId])->fetchColumn();
    foreach ($teams as $tid) {
        $n = (int)mm_q('SELECT COUNT(*) FROM kr_room_players WHERE room_id = ? AND team_id = ?', [$roomId, $tid])->fetchColumn();
        for (; $n < MM_TEAM_MIN; $n++) {
            $nr++;
            mm_q('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen) VALUES (?, ?, ?, NULL, ?, NOW())',
                [$roomId, 'bot_' . bin2hex(random_bytes(6)), 'Bot ' . $nr, $tid]);
        }
    }
    mm_ok();
}

if ($aktion === 'bots_remove') {
    if (!$isHost || !dev_mode_on()) mm_fail(403, 'dev_only');
    if (!in_array($phase, ['lobby', 'auswertung'], true)) mm_fail(409, 'running');
    mm_q("DELETE FROM kr_room_players WHERE room_id = ? AND LEFT(discord_id, 4) = 'bot_'", [$roomId]);
    mm_ok();
}

if ($aktion === 'team_add') {
    if (!$isHost) mm_fail(403, 'host_only');
    if (!in_array($phase, ['lobby', 'auswertung'], true)) mm_fail(409, 'running');
    $anz = (int)mm_q('SELECT COUNT(*) FROM kr_teams WHERE room_id = ?', [$roomId])->fetchColumn();
    if ($anz >= 8) mm_fail(400, 'teams_max');
    $farben = ['#e63946', '#2a9d8f', '#f4a261', '#7b2ff7', '#43aa8b', '#f15bb5', '#4cc9f0', '#f9c74f'];
    mm_q('INSERT INTO kr_teams (room_id, name, color, points, sort) VALUES (?, ?, ?, 0, ?)',
        [$roomId, 'Team ' . ($anz + 1), $farben[$anz % count($farben)], $anz + 1]);
    mm_ok();
}

if ($aktion === 'team_loeschen') {
    if (!$isHost) mm_fail(403, 'host_only');
    if (!in_array($phase, ['lobby', 'auswertung'], true)) mm_fail(409, 'running');
    $team = (int)($_POST['team_id'] ?? 0);
    if (!mm_q('SELECT 1 FROM kr_teams WHERE id = ? AND room_id = ?', [$team, $roomId])->fetchColumn()) mm_fail(404, 'team');
    mm_q('UPDATE kr_room_players SET team_id = NULL WHERE room_id = ? AND team_id = ?', [$roomId, $team]);
    mm_q('DELETE FROM kr_teams WHERE id = ? AND room_id = ?', [$team, $roomId]);
    mm_ok();
}

if ($aktion === 'team_setzen') {
    if (!$isHost) mm_fail(403, 'host_only');
    if (!in_array($phase, ['lobby', 'auswertung'], true)) mm_fail(409, 'running');
    $spieler = (string)($_POST['discord_id'] ?? '');
    $team = (int)($_POST['team_id'] ?? 0);
    if ($team > 0 && !mm_q('SELECT 1 FROM kr_teams WHERE id = ? AND room_id = ?', [$team, $roomId])->fetchColumn()) mm_fail(404, 'team');
    mm_q('UPDATE kr_room_players SET team_id = ? WHERE room_id = ? AND discord_id = ?', [$team ?: null, $roomId, $spieler]);
    mm_ok();
}

if ($aktion === 'wort_add') {
    if (!$isHost) mm_fail(403, 'host_only');
    $wort_neu = trim((string)($_POST['wort'] ?? ''));
    if ($wort_neu === '' || mb_strlen($wort_neu, 'UTF-8') > 80) mm_fail(400, 'wort_laenge');
    mm_q('INSERT INTO kr_mm_woerter (room_id, wort) VALUES (?, ?)', [$roomId, $wort_neu]);
    mm_ok();
}

if ($aktion === 'start') {
    if (!$isHost) mm_fail(403, 'host_only');
    if (!in_array($phase, ['lobby', 'auswertung'], true)) mm_fail(409, 'running');
    $fehler = mm_teams_fehler($roomId);
    if ($fehler !== null) mm_fail(409, $fehler);

    hs_apply_pending($roomId);
    $sprache = ($_POST['sprache'] ?? 'de') === 'en' ? 'en' : 'de';
    $woerter = mm_woerter($roomId, $sprache);
    if (!$woerter) mm_fail(500, 'woerter');
    $neuesWort = $woerter[random_int(0, count($woerter) - 1)];
    $neueRunde = $runde + 1;
    $zeit = max(10, (int)hs_value($roomId, 'zeit_frage', MM_ZEIT_STANDARD));

    mm_q("UPDATE kr_mm_game SET phase = 'malen', runde = ?, maler_id = ?, wort = ?, ende_am = NOW() + INTERVAL ? SECOND WHERE room_id = ?",
        [$neueRunde, mm_maler($roomId, $neueRunde), $neuesWort, $zeit, $roomId]);
    mm_ok();
}

if ($aktion === 'strich') {
    if ($phase !== 'malen' || $me !== $maler) mm_fail(403, 'not_painter');
    $zug = (string)($_POST['zug'] ?? '');
    if ($zug === '' || strlen($zug) > 20000) mm_fail(400, 'zug');
    $daten = json_decode($zug, true);
    if (!is_array($daten) || !isset($daten['p']) || !is_array($daten['p'])) mm_fail(400, 'zug');
    mm_q('INSERT INTO kr_mm_striche (room_id, runde, zug) VALUES (?, ?, ?)', [$roomId, $runde, $zug]);
    mm_ok();
}

if ($aktion === 'raten') {
    if ($phase !== 'malen') mm_fail(409, 'not_running');
    if ($me === $maler) mm_fail(403, 'painter');
    $team = mm_q('SELECT team_id FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
    if (!$team) mm_fail(403, 'no_team');
    $team = (int)$team;
    // Nur das Team des Malers rät
    $malerTeam = mm_q('SELECT team_id FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $maler])->fetchColumn();
    if (!$malerTeam || (int)$malerTeam !== $team) mm_fail(403, 'not_painter_team');
    $hatSchon = (int)mm_q('SELECT COUNT(*) FROM kr_mm_treffer WHERE room_id = ? AND runde = ? AND team_id = ?', [$roomId, $runde, $team])->fetchColumn();
    if ($hatSchon) mm_fail(409, 'team_done');

    $text = trim((string)($_POST['text'] ?? ''));
    if ($text === '' || mb_strlen($text, 'UTF-8') > 80) mm_fail(400, 'text');

    if (mm_ist_treffer($wort, $text, $roomId, $runde, $me)) {
        // Richtig: Team bekommt einen Punkt, das Wort bleibt verborgen
        mm_q('INSERT IGNORE INTO kr_mm_treffer (room_id, runde, team_id) VALUES (?, ?, ?)', [$roomId, $runde, $team]);
        mm_q('UPDATE kr_teams SET points = points + ? WHERE id = ? AND room_id = ?', [MM_PUNKTE, $team, $roomId]);
        mm_q('INSERT INTO kr_mm_chat (room_id, runde, discord_id, name, text, treffer) VALUES (?, ?, ?, ?, ?, 1)',
            [$roomId, $runde, $me, $meName, '']);
        // Erstes richtiges Wort stoppt die Zeit und beendet die Runde
        mm_runde_ende($roomId);
        mm_ok(['treffer' => true]);
    }
    mm_q('INSERT INTO kr_mm_chat (room_id, runde, discord_id, name, text, treffer) VALUES (?, ?, ?, ?, ?, 0)',
        [$roomId, $runde, $me, $meName, $text]);
    mm_ok(['treffer' => false]);
}

if ($aktion === 'beenden') {
    if (!$isHost) mm_fail(403, 'host_only');
    mm_q("UPDATE kr_mm_game SET phase = 'lobby', maler_id = NULL, wort = NULL, ende_am = NULL WHERE room_id = ?", [$roomId]);
    mm_ok();
}

if ($aktion !== 'state') mm_fail(400, 'unknown_action');

// Status für alle Spieler
$spiel = mm_game($roomId);
$phase = (string)$spiel['phase'];
$runde = (int)$spiel['runde'];
$maler = $spiel['maler_id'] ?? null;
$wort = (string)($spiel['wort'] ?? '');
$ende = $spiel['ende_am'] ? max(0, strtotime($spiel['ende_am']) - time()) : 0;

$seit = max(0, (int)($_GET['seit'] ?? 0));
$chatSeit = max(0, (int)($_GET['chat'] ?? 0));

$striche = [];
if ($runde > 0) {
    $st = mm_q('SELECT id, zug FROM kr_mm_striche WHERE room_id = ? AND runde = ? AND id > ? ORDER BY id LIMIT 500', [$roomId, $runde, $seit]);
    foreach ($st->fetchAll() as $r) $striche[] = ['id' => (int)$r['id'], 'zug' => json_decode($r['zug'], true)];
}

$chat = [];
if ($runde > 0) {
    $st = mm_q('SELECT id, name, text, treffer FROM kr_mm_chat WHERE room_id = ? AND runde = ? AND id > ? ORDER BY id LIMIT 100', [$roomId, $runde, $chatSeit]);
    foreach ($st->fetchAll() as $r) $chat[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'text' => $r['text'], 'treffer' => (bool)$r['treffer']];
}

$treffer = [];
if ($runde > 0) {
    foreach (mm_q('SELECT team_id FROM kr_mm_treffer WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll(PDO::FETCH_COLUMN) as $tid) $treffer[] = (int)$tid;
}

$teams = mm_q('SELECT id, name, color, points FROM kr_teams WHERE room_id = ? ORDER BY sort, id', [$roomId])->fetchAll();
$spielerListe = mm_q('SELECT discord_id, username, team_id, last_seen > NOW() - INTERVAL 10 SECOND AS online
    FROM kr_room_players WHERE room_id = ? AND (LEFT(discord_id, 4) = \'bot_\' OR last_seen > NOW() - INTERVAL 10 SECOND) ORDER BY username', [$roomId])->fetchAll();

// Nur Teammitglieder dürfen raten
$meinTeam = null;
foreach ($spielerListe as $sp) if ((string)$sp['discord_id'] === $me && $sp['team_id']) $meinTeam = (int)$sp['team_id'];
$malerTeam = null;
foreach ($spielerListe as $sp) if ((string)$sp['discord_id'] === (string)$maler && $sp['team_id']) $malerTeam = (int)$sp['team_id'];

$malerName = '';
foreach ($spielerListe as $sp) if ((string)$sp['discord_id'] === (string)$maler) $malerName = (string)$sp['username'];

$zeigeWort = $phase === 'auswertung' || ($phase === 'malen' && $me === (string)$maler);

mm_ok([
    'phase' => $phase,
    'runde' => $runde,
    'ende_sek' => $ende,
    'maler_id' => $maler,
    'maler_name' => $malerName,
    'wort' => $zeigeWort ? $wort : null,
    'ich' => $me,
    'host' => $isHost,
    'teams' => array_map(fn($t) => ['id' => (int)$t['id'], 'name' => $t['name'], 'color' => $t['color'], 'points' => (int)$t['points']], $teams),
    'treffer' => $treffer,
    'ich_team' => $meinTeam,
    'maler_team' => $malerTeam,
    'spieler' => array_map(fn($s) => ['id' => (string)$s['discord_id'], 'name' => $s['username'], 'team' => $s['team_id'] ? (int)$s['team_id'] : null, 'bot' => mm_ist_bot((string)$s['discord_id']), 'online' => mm_ist_bot((string)$s['discord_id']) || (bool)$s['online']], $spielerListe),
    'striche' => $striche,
    'chat' => $chat,
    'teams_fehler' => mm_teams_fehler($roomId),
]);
