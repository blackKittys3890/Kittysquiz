<?php
// Version 1.2
// Stadt, Land, Lüge: Schnittstelle für Start, Antworten, Fertig, Abstimmung und Status.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/slg_lib.php';

header('Content-Type: application/json; charset=utf-8');
slg_schema();

function slg_fail(int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function slg_ok(array $d = []): void {
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) slg_fail(403, 'login');
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = slg_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) slg_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);

$mitglied = slg_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$isHost && !$mitglied) slg_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');
if ($aktion !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') slg_fail(405, 'post');

slg_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
slg_q('INSERT IGNORE INTO kr_slg_game (room_id) VALUES (?)', [$roomId]);
slg_bots_tick($roomId);
slg_pruefe($roomId);

$g = slg_q('SELECT * FROM kr_slg_game WHERE room_id = ?', [$roomId])->fetch();
$aktiv = slg_spieler($roomId);
$aktivIds = array_map(fn($p) => (string)$p['discord_id'], $aktiv);

if ($aktion === 'lostopf_add') {
    $text = mb_substr(trim((string)($_POST['kategorie'] ?? '')), 0, 60, 'UTF-8');
    if ($text === '') slg_fail(400, 'kat');
    slg_q('INSERT IGNORE INTO kr_slg_lostopf (room_id, discord_id, kategorie) VALUES (?, ?, ?)', [$roomId, $me, $text]);
    slg_ok();
}

if ($aktion === 'lostopf_del') {
    $text = (string)($_POST['kategorie'] ?? '');
    slg_q('DELETE FROM kr_slg_lostopf WHERE room_id = ? AND discord_id = ? AND kategorie = ?', [$roomId, $me, $text]);
    slg_ok();
}

if ($aktion === 'start') {
    if (!$isHost) slg_fail(403, 'host_only');
    if (!in_array($g['phase'], ['aus', 'ende'], true)) slg_fail(409, 'running');
    if (!slg_neue_runde($roomId)) slg_fail(409, 'zu_wenige');
    slg_ok();
}

if ($aktion === 'speichern') {
    if ($g['phase'] !== 'schreiben') slg_fail(409, 'nicht_schreiben');
    $rolle = slg_q('SELECT 1 FROM kr_slg_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
    if (!$rolle) slg_fail(403, 'not_in_round');
    $idx = (int)($_POST['kat'] ?? -1);
    if ($idx < 0 || $idx > 4) slg_fail(400, 'kat');
    $text = mb_substr(trim((string)($_POST['antwort'] ?? '')), 0, 60, 'UTF-8');
    if ($text === '') {
        slg_q('DELETE FROM kr_slg_antworten WHERE room_id = ? AND discord_id = ? AND kat_idx = ?', [$roomId, $me, $idx]);
    } else {
        slg_q('INSERT INTO kr_slg_antworten (room_id, discord_id, kat_idx, antwort) VALUES (?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE antwort = VALUES(antwort)', [$roomId, $me, $idx, $text]);
    }
    slg_ok();
}

if ($aktion === 'fertig') {
    if ($g['phase'] !== 'schreiben') slg_fail(409, 'nicht_schreiben');
    $rolle = slg_q('SELECT 1 FROM kr_slg_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
    if (!$rolle) slg_fail(403, 'not_in_round');
    slg_q('UPDATE kr_slg_rollen SET fertig = 1 WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
    // Der erste Fertige startet den 15-Sekunden-Countdown
    slg_q("UPDATE kr_slg_game SET ende_ms = FLOOR(UNIX_TIMESTAMP(NOW(3)) * 1000) + 15000 WHERE room_id = ? AND phase = 'schreiben' AND ende_ms = 0", [$roomId]);
    slg_pruefe($roomId);
    slg_ok();
}

if ($aktion === 'abstimmung') {
    if (!$isHost) slg_fail(403, 'host_only');
    if ($g['phase'] !== 'schreiben') slg_fail(409, 'nicht_schreiben');
    slg_q("UPDATE kr_slg_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'schreiben'", [$roomId]);
    slg_ok();
}

if ($aktion === 'vote') {
    if ($g['phase'] !== 'abstimmung') slg_fail(409, 'nicht_abstimmung');
    $rolle = slg_q('SELECT 1 FROM kr_slg_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
    if (!$rolle) slg_fail(403, 'not_in_round');
    $ziel = (string)($_POST['ziel'] ?? '');
    if ($ziel === '' || $ziel === $me || !in_array($ziel, $aktivIds, true)) slg_fail(400, 'ziel');
    slg_q('INSERT INTO kr_slg_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$roomId, (int)$g['runde'], $me, $ziel]);
    $gewaehlt = (int)slg_q('SELECT COUNT(DISTINCT waehler) FROM kr_slg_stimmen WHERE room_id = ? AND runde = ?', [$roomId, (int)$g['runde']])->fetchColumn();
    if ($aktivIds && $gewaehlt >= count($aktivIds)) slg_auszaehlen($roomId);
    slg_ok();
}

if ($aktion === 'auszaehlen') {
    if (!$isHost) slg_fail(403, 'host_only');
    if ($g['phase'] !== 'abstimmung') slg_fail(409, 'nicht_abstimmung');
    slg_auszaehlen($roomId);
    slg_ok();
}

if ($aktion !== 'state') slg_fail(400, 'action');

// ---------- Status ----------
$g = slg_q('SELECT * FROM kr_slg_game WHERE room_id = ?', [$roomId])->fetch();
$kategorien = $g['kategorien'] ? json_decode((string)$g['kategorien'], true) : [];
$namen = [];
foreach ($aktiv as $p) $namen[(string)$p['discord_id']] = $p['username'] ?: 'Spieler';

$rolle = slg_q('SELECT imposter, markiert, fertig FROM kr_slg_rollen WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetch();
$ichImposter = $rolle && (int)$rolle['imposter'] === 1;
$markiert = ($rolle && $ichImposter) ? json_decode((string)$rolle['markiert'], true) : [];
$fertigIch = $rolle ? (int)$rolle['fertig'] === 1 : false;

$meine = [];
foreach (slg_q('SELECT kat_idx, antwort FROM kr_slg_antworten WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchAll() as $a) {
    $meine[(string)$a['kat_idx']] = $a['antwort'];
}

// Abstimmung und Auswertung: alle Antworten, nach Kategorie sortiert
$liste = [];
if (in_array($g['phase'], ['abstimmung', 'ende'], true)) {
    $alle = slg_q('SELECT discord_id, kat_idx, antwort FROM kr_slg_antworten WHERE room_id = ? ORDER BY kat_idx, discord_id', [$roomId])->fetchAll();
    foreach ($kategorien as $i => $kat) {
        $eintraege = [];
        foreach ($alle as $a) {
            if ((int)$a['kat_idx'] === $i) $eintraege[] = ['name' => $namen[(string)$a['discord_id']] ?? 'Spieler', 'text' => $a['antwort']];
        }
        $liste[] = ['kategorie' => $kat, 'eintraege' => $eintraege];
    }
}

$meineStimme = null;
$abgestimmt = 0;
if ($g['phase'] === 'abstimmung') {
    foreach (slg_q('SELECT waehler, ziel FROM kr_slg_stimmen WHERE room_id = ? AND runde = ?', [$roomId, (int)$g['runde']])->fetchAll() as $s) {
        if ((string)$s['waehler'] === $me) $meineStimme = (string)$s['ziel'];
        if (in_array((string)$s['waehler'], $aktivIds, true)) $abgestimmt++;
    }
}

$aufloesung = [];
if ($g['phase'] === 'ende') {
    foreach (slg_q('SELECT discord_id FROM kr_slg_rollen WHERE room_id = ? AND imposter = 1', [$roomId])->fetchAll() as $r) {
        $aufloesung[] = $namen[(string)$r['discord_id']] ?? 'Spieler';
    }
}

slg_ok([
    'phase' => $g['phase'],
    'runde' => (int)$g['runde'],
    'buchstabe' => $g['buchstabe'],
    'kategorien' => $kategorien,
    'meine' => (object)$meine,
    'fertig' => $fertigIch,
    'ende_ms' => (int)$g['ende_ms'],
    'now_ms' => (int)slg_q('SELECT FLOOR(UNIX_TIMESTAMP(NOW(3)) * 1000)')->fetchColumn(),
    'ich_imposter' => $ichImposter,
    'markiert' => array_map(fn($i) => $kategorien[$i] ?? '', $markiert),
    'liste' => $liste,
    'spieler' => array_map(fn($p) => ['id' => (string)$p['discord_id'], 'name' => $p['username'] ?: 'Spieler', 'eigene' => (string)$p['discord_id'] === $me], $aktiv),
    'meineStimme' => $meineStimme,
    'abgestimmt' => $abgestimmt,
    'abstimmende' => count($aktivIds),
    'gefangen' => $g['gefangen'] !== null ? ($namen[(string)$g['gefangen']] ?? 'Spieler') : null,
    'gewinner' => $g['gewinner'],
    'aufloesung' => $aufloesung,
    'isHost' => $isHost,
    'lostopf' => array_map(fn($r) => [
        'kategorie' => (string)$r['kategorie'],
        'name' => $namen[(string)$r['discord_id']] ?? 'Spieler',
        'eigene' => (string)$r['discord_id'] === $me,
    ], slg_q('SELECT discord_id, kategorie FROM kr_slg_lostopf WHERE room_id = ? ORDER BY kategorie, discord_id', [$roomId])->fetchAll()),
]);
