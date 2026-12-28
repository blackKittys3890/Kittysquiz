<?php
// Version 1.6
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/rate_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$login = trim($_POST['login'] ?? '');
$password = $_POST['password'] ?? '';
$row = null;

// Brute-Force-Schutz: 50 Anmeldeversuche pro IP in 15 Minuten (Schul-WLAN teilt sich eine IP)
if (!rate_hit('login:ip:' . rate_ip(), 50, 900)) {
    $_SESSION['login_error'] = 'Zu viele Versuche. Bitte warte ein paar Minuten.';
    header('Location: index.php');
    exit;
}

// Mit E-Mail oder Benutzername anmelden
if (str_contains($login, '@')) {
    $st = db()->prepare('SELECT user_key FROM kr_emails WHERE email = ?');
    $st->execute([strtolower($login)]);
    $key = (string)$st->fetchColumn();
    if (str_starts_with($key, 'local_')) {
        $st = db()->prepare('SELECT id, username, avatar, password_hash, totp_secret FROM kr_users WHERE id = ?');
        $st->execute([(int)substr($key, 6)]);
        $row = $st->fetch();
    }
} else {
    $st = db()->prepare('SELECT id, username, avatar, password_hash, totp_secret FROM kr_users WHERE username = ?');
    $st->execute([$login]);
    $row = $st->fetch();
}

if (!$row || !password_verify($password, $row['password_hash'])) {
    $_SESSION['login_error'] = 'Benutzername/E-Mail oder Passwort ist falsch.';
    header('Location: index.php');
    exit;
}

// 2FA aktiv: erst den Code abfragen
if (!empty($row['totp_secret'])) {
    $_SESSION['pending_2fa'] = ['id' => (int)$row['id'], 'remember' => !empty($_POST['remember']), 'tries' => 0];
    header('Location: 2fa_login.php');
    exit;
}

session_regenerate_id(true);
$user = [
    'id'         => canonical_key('local_' . $row['id']),
    'name'       => $row['username'],
    'username'   => $row['username'],
    'avatar'     => $row['avatar'],
    'premium'    => 0,
    'decoration' => null,
];
$_SESSION['discord_user'] = $user;
// Kurze Begrüßung nach dem Anmelden (wird in der Lobby einmal angezeigt)
$_SESSION['begruessung'] = (string)($_SESSION['discord_user']['name'] ?? $_SESSION['discord_user']['username'] ?? '');


if (!empty($_POST['remember'])) {
    remember_set($user);
}

$target = $_SESSION['after_login'] ?? 'lobby.php';
unset($_SESSION['after_login']);
header('Location: ' . $target);
exit;
// Version 1.6
