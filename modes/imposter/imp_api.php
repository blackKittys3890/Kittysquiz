<?php
// Version 1.0
// Imposter-Wortspiel: Schnittstelle für Start, Runde, Abstimmung, Tipp und Status.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/imp_lib.php';

header('Content-Type: application/json; charset=utf-8');
imp_schema();

function imp_fail(int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function imp_ok(array $d = []): void {
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) imp_fail(403, 'login');
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = imp_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) imp_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);

$mitglied = imp_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$isHost && !$mitglied) imp_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');
if ($aktion !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') imp_fail(405, 'post');

imp_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
imp_q('INSERT IGNORE INTO kr_imp_game (room_id) VALUES (?)', [$roomId]);

$g = imp_q('SELECT * FROM kr_imp_game WHERE room_id = ?', [$roomId])->fetch();
$aktiv = imp_spieler($roomId);
$aktivIds = array_map(fn($p) => (string)$p['discord_id'], $aktiv);

if ($aktion === 'start') {
    if (!$isHost) imp_fail(403, 'host_only');
    if (!in_array($g['phase'], ['aus', 'ende'], true)) imp_fail(409, 'running');
    if (!imp_neue_runde($roomId)) imp_fail(409, 'zu_wenige');
    imp_ok();
}

if ($aktion === 'weiter') {
    // Von der Rolle zur Sprecherrunde (nur Host)
    if (!$isHost) imp_fail(403, 'host_only');
    if ($g['phase'] !== 'rolle') imp_fail(409, 'nicht_rolle');
    imp_q("UPDATE kr_imp_game SET phase = 'sprecher' WHERE room_id = ? AND phase = 'rolle'", [$roomId]);
    imp_ok();
}

if ($aktion === 'abstimmung') {
    if (!$isHost) imp_fail(403, 'host_only');
    if ($g['phase'] !== 'sprecher') imp_fail(409, 'nicht_sprecher');
    imp_q("UPDATE kr_imp_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'sprecher'", [$roomId]);
    imp_ok();
}

if ($aktion === 'vote') {
    if ($g['phase'] !== 'abstimmung') imp_fail(409, 'nicht_abstimmung');
    $ziel = (string)($_POST['ziel'] ?? '');
    if ($ziel === '' || $ziel === $me || !in_array($ziel, $aktivIds, true)) imp_fail(400, 'ziel');
    imp_q('INSERT INTO kr_imp_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$roomId, (int)$g['runde'], $me, $ziel]);
    imp_ok();
}

if ($aktion === 'auszaehlen') {
    if (!$isHost) imp_fail(403, 'host_only');
    if ($g['phase'] !== 'abstimmung') imp_fail(409, 'nicht_abstimmung');
    imp_auszaehlen($roomId);
    imp_ok();
}

if ($aktion === 'tipp') {
    if ($g['phase'] !== 'tipp') imp_fail(409, 'nicht_tipp');
    if ((string)$g['gefangen'] !== $me) imp_fail(403, 'nicht_gefangen');
    $tipp = trim((string)($_POST['tipp'] ?? ''));
    if ($tipp === '') imp_fail(400, 'leer');
    imp_tipp_auswerten($roomId, $tipp);
    imp_ok();
}

if ($aktion !== 'state') imp_fail(400, 'action');

// ---------- Status ----------
$g = imp_q('SELECT * FROM kr_imp_game WHERE room_id = ?', [$roomId])->fetch();
$rolle = imp_q('SELECT imposter FROM kr_imp_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
$ichImposter = $rolle !== false && (int)$rolle === 1;
$darfSehen = $rolle !== false;
$reihe = $g['reihenfolge'] ? json_decode((string)$g['reihenfolge'], true) : [];
$namen = [];
foreach ($aktiv as $p) $namen[(string)$p['discord_id']] = $p['username'] ?: 'Spieler';
$sprecher = [];
foreach ($reihe as $id) {
    if (isset($namen[$id])) $sprecher[] = ['id' => $id, 'name' => $namen[$id], 'eigene' => $id === $me];
}

$meineStimme = null;
$abgestimmt = 0;
if ($g['phase'] === 'abstimmung') {
    foreach (imp_q('SELECT waehler, ziel FROM kr_imp_stimmen WHERE room_id = ? AND runde = ?', [$roomId, (int)$g['runde']])->fetchAll() as $s) {
        if ((string)$s['waehler'] === $me) $meineStimme = (string)$s['ziel'];
        if (in_array((string)$s['waehler'], $aktivIds, true)) $abgestimmt++;
    }
}

// Auflösung: alle Imposter nennen, sobald das Spiel vorbei ist
$aufloesung = null;
if ($g['phase'] === 'ende') {
    $imp = imp_q('SELECT discord_id FROM kr_imp_rollen WHERE room_id = ? AND imposter = 1', [$roomId])->fetchAll();
    $aufloesung = array_map(fn($r) => ['id' => (string)$r['discord_id'], 'name' => $namen[(string)$r['discord_id']] ?? 'Spieler'], $imp);
}

imp_ok([
    'phase' => $g['phase'],
    'runde' => (int)$g['runde'],
    'darf_sehen' => $darfSehen,
    'ich_imposter' => $ichImposter,
    'kategorie' => $darfSehen ? $g['kategorie'] : null,
    'wort' => ($darfSehen && !$ichImposter) ? $g['wort'] : null,
    'sprecher' => $sprecher,
    'spieler' => array_map(fn($p) => ['id' => (string)$p['discord_id'], 'name' => $p['username'] ?: 'Spieler', 'eigene' => (string)$p['discord_id'] === $me], $aktiv),
    'meineStimme' => $meineStimme,
    'abgestimmt' => $abgestimmt,
    'abstimmende' => count($aktivIds),
    'gefangen' => $g['gefangen'] !== null ? ['id' => (string)$g['gefangen'], 'name' => $namen[(string)$g['gefangen']] ?? 'Spieler'] : null,
    'ich_gefangen' => (string)$g['gefangen'] === $me && $g['gefangen'] !== null,
    'tipp' => $g['tipp'],
    'gewinner' => $g['gewinner'],
    'aufloesung' => $aufloesung,
    'wort_aufgeloest' => $g['phase'] === 'ende' ? $g['wort'] : null,
    'kategorie_aufgeloest' => $g['phase'] === 'ende' ? $g['kategorie'] : null,
    'isHost' => $isHost,
]);
