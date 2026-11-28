<?php
// Version 1.1
// Fügt ein Testkonto in den Raum ein oder entfernt es. Nur der Host des Raums, nur eigene Testkonten.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/dev_panel_lib.php';

$back = (string)($_POST['back'] ?? '/lobby.php');
if (!str_starts_with($back, '/')) $back = '/lobby.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && dev_mode_on() && hash_equals(dev_csrf(), (string)($_POST['csrf'] ?? ''))) {
    $code = strtoupper(trim((string)($_POST['code'] ?? '')));
    $action = (string)($_POST['action'] ?? '');
    $tid = (int)($_POST['id'] ?? 0);

    $r = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
    $r->execute([$code]);
    $room = $r->fetch();

    if ($action === 'ping') {
        // Herzschlag für alle eigenen Testkonten im Raum, sonst fallen sie nach 10 Sekunden aus den Listen
        header('Content-Type: application/json; charset=utf-8');
        if ($room && (string)$room['host_id'] === dev_real_key()) {
            db()->prepare('UPDATE kr_room_players SET last_seen = NOW()
                           WHERE room_id = ? AND discord_id IN (SELECT user_key FROM kr_test_users WHERE owner_key = ?)')
                ->execute([(int)$room['id'], dev_real_key()]);
            echo json_encode(['ok' => true]);
        } else {
            http_response_code(403);
            echo json_encode(['ok' => false]);
        }
        exit;
    }

    $t = db()->prepare('SELECT user_key, display_name FROM kr_test_users WHERE id = ? AND owner_key = ?');
    $t->execute([$tid, dev_real_key()]);
    $test = $t->fetch();

    if ($room && $test && (string)$room['host_id'] === dev_real_key()) {
        $rid = (int)$room['id'];
        if ($action === 'add') {
            db()->prepare('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
                           VALUES (?, ?, ?, NULL, NULL, NOW())
                           ON DUPLICATE KEY UPDATE username = VALUES(username), last_seen = NOW()')
                ->execute([$rid, $test['user_key'], $test['display_name']]);
        } elseif ($action === 'remove') {
            db()->prepare('DELETE FROM kr_room_players WHERE room_id = ? AND discord_id = ?')
                ->execute([$rid, $test['user_key']]);
        }
    }
}
header('Location: ' . $back);
exit;
