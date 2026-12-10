<?php
// Version 1.0
// Raumcode auf der Startseite: angemeldete Spieler gehen direkt in den Raum, alle anderen über den Gast-Namen.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/rate_lib.php';
require_once __DIR__ . '/modes/host_settings_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}
if (!rate_hit('raumcode:ip:' . rate_ip(), 30, 900)) {
    $_SESSION['login_error'] = 'Zu viele Versuche. Bitte warte ein paar Minuten.';
    header('Location: index.php');
    exit;
}
$code = strtoupper(trim((string)($_POST['code'] ?? '')));
if (!preg_match('/^[A-Z0-9]{4,10}$/', $code)) {
    $_SESSION['login_error'] = 'Bitte gib einen gültigen Raumcode ein.';
    header('Location: index.php');
    exit;
}
$st = db()->prepare('SELECT code, mode FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) {
    $_SESSION['login_error'] = 'Diesen Raum gibt es nicht.';
    header('Location: index.php');
    exit;
}
if (!empty($_SESSION['discord_user'])) {
    header('Location: ' . hs_mode_url((string)$room['mode'], (string)$room['code']));
} else {
    header('Location: gast_login.php?code=' . urlencode((string)$room['code']));
}
exit;
