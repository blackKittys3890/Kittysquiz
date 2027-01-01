<?php
// Version 1.0
// Speichert die Kontoeinstellungen aus der Abfrage nach dem Anmelden und dem Einstellungs-Tab.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/prefs_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$user || is_guest()) {
    header('Location: /lobby.php');
    exit;
}

$csrf = (string)($_POST['csrf'] ?? '');
if (!hash_equals(prefs_csrf(), $csrf)) {
    header('Location: /lobby.php');
    exit;
}

$userKey = (string)$user['id'];
$prefs = prefs_get($userKey);
$boardSize = $prefs['board_size'];
if (array_key_exists('board_size', $_POST)) {
    $postedBoardSize = (string)$_POST['board_size'];
    if (!in_array($postedBoardSize, ['auto', 'compact', 'large'], true)) {
        http_response_code(400);
        exit('Ungültige Board-Größe.');
    }
    $boardSize = $postedBoardSize;
}

prefs_set($userKey, isset($_POST['farbenblind']), isset($_POST['vorlesen']), $boardSize);

// Rücksprung nur auf zwei bekannte Ziele, sonst die Lobby
$ziel = (string)($_POST['zurueck'] ?? '');
$erlaubt = ['/lobby.php', '/profile/index.php#einstellungen'];
if (!in_array($ziel, $erlaubt, true)) $ziel = '/lobby.php';
header('Location: ' . $ziel);
exit;
