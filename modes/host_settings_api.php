<?php
// Version 1.2
// Host-Menü: speichert Runden-Regeln und wechselt den Modus. Nur der Host darf das.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once __DIR__ . '/host_settings_lib.php';

header('Content-Type: application/json; charset=utf-8');

function hs_json(array $d, int $status = 200): void {
    http_response_code($status);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) hs_json(['ok' => false, 'error' => t('hs.err_login')], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') hs_json(['ok' => false, 'error' => t('hs.err_post')], 405);

$code = strtoupper($_GET['code'] ?? $_POST['code'] ?? '');
$room = hs_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) hs_json(['ok' => false, 'error' => t('hs.err_raum')], 404);
$roomId = (int)$room['id'];
$isOwner = (string)$room['host_id'] === (string)$user['id'];
if (!kr_room_is_host($roomId, (string)$user['id'], (string)$room['host_id'])) {
    hs_json(['ok' => false, 'error' => t('hs.err_nur_host')], 403);
}

$action = $_POST['action'] ?? '';

if ($action === 'list_hosts') {
    if (!$isOwner) hs_json(['ok' => false, 'error' => t('hs.err_nur_host')], 403);
    $players = hs_q('SELECT p.discord_id, p.username
        FROM kr_room_players p
        WHERE p.room_id = ? AND p.discord_id <> ?
        ORDER BY p.username, p.discord_id', [$roomId, (string)$room['host_id']])->fetchAll();
    hs_json(['ok' => true, 'hosts' => hs_hosts($roomId), 'players' => $players]);
}

if ($action === 'add_host' || $action === 'remove_host') {
    if (!$isOwner) hs_json(['ok' => false, 'error' => t('hs.err_nur_host')], 403);
    $target = trim((string)($_POST['discord_id'] ?? ''));
    if ($target === '' || $target === (string)$room['host_id']) {
        hs_json(['ok' => false, 'error' => t('hs.err_unbekannt')], 400);
    }
    if ($action === 'add_host') {
        if (!hs_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $target])->fetchColumn()) {
            hs_json(['ok' => false, 'error' => t('hs.err_unbekannt')], 400);
        }
        hs_ensure_hosts_table();
        hs_q('INSERT IGNORE INTO kr_room_hosts (room_id, discord_id) VALUES (?, ?)', [$roomId, $target]);
    } else {
        hs_ensure_hosts_table();
        hs_q('DELETE FROM kr_room_hosts WHERE room_id = ? AND discord_id = ?', [$roomId, $target]);
    }
    hs_json(['ok' => true]);
}

if ($action === 'save_setting') {
    $key  = $_POST['skey'] ?? '';
    $defs = hs_defs();
    if (!isset($defs[$key])) hs_json(['ok' => false, 'error' => t('hs.err_unbekannt')], 400);
    $def = $defs[$key];
    $val = filter_var($_POST['value'] ?? null, FILTER_VALIDATE_INT);
    if (isset($def['choices'])) {
        if ($val === false || !array_key_exists($val, $def['choices'])) hs_json(['ok' => false, 'error' => t('hs.err_auswahl')], 400);
    } elseif ($val === false || $val < $def['min'] || $val > $def['max']) {
        hs_json(['ok' => false, 'error' => t('hs.err_bereich', ['min' => $def['min'], 'max' => $def['max']])], 400);
    }
    if (($_POST['wirkung'] ?? 'sofort') === 'runde') {
        hs_save_pending($roomId, $key, $val);
        $text = t('hm.gespeichert_runde');
    } else {
        hs_save_now($roomId, $key, $val);
        hs_sync_now($roomId, $key, $val);
        $text = t('hm.gespeichert_sofort');
    }
    hs_json(['ok' => true, 'text' => $text]);
}

if ($action === 'switch_mode') {
    $mode = $_POST['switch_mode'] ?? '';
    if (!array_key_exists($mode, hs_mode_urls()) || (function_exists('mode_selectable') && !mode_selectable($mode))) {
        hs_json(['ok' => false, 'error' => t('hs.err_modus')], 400);
    }
    hs_q('UPDATE kr_rooms SET mode = ? WHERE id = ?', [$mode, $roomId]);
    if ($mode === 'schnellmodus') hs_q('UPDATE kr_rooms SET board_round = 1 WHERE id = ?', [$roomId]);
    hs_json(['ok' => true, 'redirect' => hs_mode_url($mode, $code)]);
}

hs_json(['ok' => false, 'error' => t('hs.err_aktion')], 400);
