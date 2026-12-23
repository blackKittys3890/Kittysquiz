<?php
// Version 1.1
// Kategorien-Bombe: Schnittstelle für Start, Weitergeben, Stopp und Status.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/kb_lib.php';

header('Content-Type: application/json; charset=utf-8');
kb_schema();

function kb_fail(int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function kb_ok(array $d = []): void {
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) kb_fail(403, 'login');
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = kb_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) kb_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = (string)$room['host_id'] === $me;

$mitglied = kb_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$isHost && !$mitglied) kb_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');
if ($aktion !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') kb_fail(405, 'post');

kb_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
kb_q('INSERT IGNORE INTO kr_kb_game (room_id) VALUES (?)', [$roomId]);
kb_pruefe($roomId);

if ($aktion === 'start') {
    if (!$isHost) kb_fail(403, 'host_only');
    $aktiv = (int)kb_q("SELECT COUNT(*) FROM kr_room_players WHERE room_id = ? AND last_seen > NOW() - INTERVAL 10 SECOND
                        AND discord_id NOT LIKE 'bot\\_%'", [$roomId])->fetchColumn();
    if ($aktiv < 2) kb_fail(409, 'zu_wenige');
    $g = kb_q('SELECT phase FROM kr_kb_game WHERE room_id = ?', [$roomId])->fetch();
    if ($g['phase'] !== 'aus') kb_fail(409, 'running');
    kb_neue_bombe($roomId, null);
    kb_ok();
}

if ($aktion === 'weiter') {
    $g = kb_q('SELECT phase, halter, ende_ms, uebergabe FROM kr_kb_game WHERE room_id = ?', [$roomId])->fetch();
    if ($g['phase'] !== 'laeuft') kb_fail(409, 'nicht_laeuft');
    if ($g['uebergabe'] === 'host') kb_fail(409, 'host_gibt');
    if ((string)$g['halter'] !== $me) kb_fail(403, 'nicht_halter');
    kb_neue_bombe($roomId, $me);
    kb_ok();
}

if ($aktion === 'modus') {
    if (!$isHost) kb_fail(403, 'host_only');
    $g = kb_q('SELECT phase FROM kr_kb_game WHERE room_id = ?', [$roomId])->fetch();
    if ($g['phase'] !== 'aus') kb_fail(409, 'running');
    kb_q('UPDATE kr_kb_game SET uebergabe = ? WHERE room_id = ?', [(string)($_POST['uebergabe'] ?? '') === 'host' ? 'host' : 'spieler', $roomId]);
    kb_ok();
}

if ($aktion === 'weitergeben') {
    if (!$isHost) kb_fail(403, 'host_only');
    $ziel = (string)($_POST['ziel'] ?? '');
    $g = kb_q('SELECT phase, uebergabe FROM kr_kb_game WHERE room_id = ?', [$roomId])->fetch();
    if ($g['uebergabe'] !== 'host') kb_fail(409, 'nicht_host_modus');
    if (!in_array($g['phase'], ['laeuft', 'wartet'], true)) kb_fail(409, 'nicht_laeuft');
    $gueltig = $ziel !== '' && kb_q("SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ? AND last_seen > NOW() - INTERVAL 10 SECOND AND discord_id NOT LIKE 'bot\\_%'", [$roomId, $ziel])->fetchColumn();
    if (!$gueltig) kb_fail(400, 'ziel');
    kb_neue_bombe($roomId, null, $ziel);
    kb_ok();
}

if ($aktion === 'stop') {
    if (!$isHost) kb_fail(403, 'host_only');
    kb_q("UPDATE kr_kb_game SET phase = 'aus', halter = NULL WHERE room_id = ?", [$roomId]);
    kb_ok();
}

if ($aktion !== 'state') kb_fail(400, 'action');

// ---------- Status ----------
$g = kb_q('SELECT * FROM kr_kb_game WHERE room_id = ?', [$roomId])->fetch();
$halter = $g['halter'] !== null ? (string)$g['halter'] : null;
$punkte = kb_q('SELECT p.discord_id, p.minus, r.username FROM kr_room_players r
    LEFT JOIN kr_kb_punkte p ON p.room_id = r.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = r.discord_id COLLATE utf8mb4_unicode_ci
    WHERE r.room_id = ? ORDER BY COALESCE(p.minus, 0) ASC, r.username', [$roomId])->fetchAll();

kb_ok([
    'phase' => $g['phase'],
    'runde' => (int)$g['runde'],
    'now_ms' => kb_now_ms(),
    'ende_ms' => (int)$g['ende_ms'],
    'ruhe_ms' => (int)$g['ruhe_ms'],
    'kategorie' => $g['kategorie'],
    'buchstabe' => $g['buchstabe'],
    'halter' => $halter !== null ? ['id' => $halter, 'name' => kb_spieler_name($roomId, $halter), 'eigene' => $halter === $me] : null,
    'ich_halter' => $halter === $me && $g['phase'] === 'laeuft',
    'punkte' => array_map(fn($p) => [
        'id' => (string)$p['discord_id'],
        'name' => $p['username'] ?: 'Spieler',
        'minus' => (int)($p['minus'] ?? 0),
        'eigene' => (string)$p['discord_id'] === $me,
    ], $punkte),
    'isHost' => $isHost,
    'uebergabe' => $g['uebergabe'] ?? 'spieler',
    'spieler' => $isHost ? array_map(fn($r) => ['id' => (string)$r['discord_id'], 'name' => $r['username'] ?: 'Spieler'], kb_q("SELECT discord_id, username FROM kr_room_players WHERE room_id = ? AND last_seen > NOW() - INTERVAL 10 SECOND AND discord_id NOT LIKE 'bot\\_%' ORDER BY username", [$roomId])->fetchAll()) : [],
]);
