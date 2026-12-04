<?php
// Version 1.0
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
if (!$user) hs_json(['ok' => false, 'error' => 'Nicht angemeldet'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') hs_json(['ok' => false, 'error' => 'POST erwartet'], 405);

$code = strtoupper($_GET['code'] ?? $_POST['code'] ?? '');
$room = hs_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) hs_json(['ok' => false, 'error' => 'Raum nicht gefunden'], 404);
if ((string)$room['host_id'] !== (string)$user['id']) hs_json(['ok' => false, 'error' => 'Nur der Host kann das'], 403);
$roomId = (int)$room['id'];

$action = $_POST['action'] ?? '';

if ($action === 'save_setting') {
    $key  = $_POST['skey'] ?? '';
    $defs = hs_defs();
    if (!isset($defs[$key])) hs_json(['ok' => false, 'error' => 'Unbekannte Einstellung'], 400);
    $def = $defs[$key];
    $val = filter_var($_POST['value'] ?? null, FILTER_VALIDATE_INT);
    if (isset($def['choices'])) {
        if ($val === false || !array_key_exists($val, $def['choices'])) hs_json(['ok' => false, 'error' => 'Bitte eine Auswahl treffen'], 400);
    } elseif ($val === false || $val < $def['min'] || $val > $def['max']) {
        hs_json(['ok' => false, 'error' => "Bitte einen Wert zwischen {$def['min']} und {$def['max']} eingeben"], 400);
    }
    if (($_POST['wirkung'] ?? 'sofort') === 'runde') {
        hs_save_pending($roomId, $key, $val);
        $text = 'Gespeichert – gilt ab der nächsten Runde';
    } else {
        hs_save_now($roomId, $key, $val);
        hs_sync_now($roomId, $key, $val);
        $text = 'Gespeichert – gilt sofort';
    }
    hs_json(['ok' => true, 'text' => $text]);
}

if ($action === 'switch_mode') {
    $mode = $_POST['switch_mode'] ?? '';
    if (!array_key_exists($mode, hs_mode_urls()) || (function_exists('mode_selectable') && !mode_selectable($mode))) {
        hs_json(['ok' => false, 'error' => 'Dieser Modus ist nicht verfügbar'], 400);
    }
    hs_q('UPDATE kr_rooms SET mode = ? WHERE id = ?', [$mode, $roomId]);
    if ($mode === 'schnellmodus') hs_q('UPDATE kr_rooms SET board_round = 1 WHERE id = ?', [$roomId]);
    hs_json(['ok' => true, 'redirect' => hs_mode_url($mode, $code)]);
}

hs_json(['ok' => false, 'error' => 'Unbekannte Aktion'], 400);
