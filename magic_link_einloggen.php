<?php
// Version 1.0
// Magic Link einlösen: meldet an und macht den Link sofort ungültig.
// Konten mit 2FA bleiben außen vor, damit der zweite Faktor nicht umgangen wird.
ini_set('display_errors', '0');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function magic_fehler(string $text): void {
    ?><!DOCTYPE html><html lang="de"><head>
    <link rel="icon" href="/icon.ico"><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anmelden per Link – KittysQuiz</title><link rel="stylesheet" href="/css/base.css?v=1.6"></head><body>
    <div class="card" style="max-width:420px;margin:40px auto;"><h2>Anmelden nicht möglich</h2>
    <p><?= htmlspecialchars($text) ?></p><p><a href="magic_link.php">Neuen Link anfordern</a> · <a href="index.php">Zur Anmeldung</a></p></div>
    </body></html><?php
    exit;
}

$raw = (string)($_GET['token'] ?? '');
$token = null;
if (preg_match('/^[a-f0-9]{64}$/', $raw)) {
    $st = db()->prepare("SELECT id, user_key FROM kr_tokens WHERE type = 'magic' AND token_hash = ? AND expires_at > NOW()");
    $st->execute([hash('sha256', $raw)]);
    $token = $st->fetch() ?: null;
}
if (!$token) {
    magic_fehler('Der Link ist ungültig oder abgelaufen.');
}

// Einmal-Nutzung: der Link wird vor allem anderen gelöscht
db()->prepare('DELETE FROM kr_tokens WHERE id = ?')->execute([(int)$token['id']]);

$userId = (int)substr((string)$token['user_key'], 6);
$st = db()->prepare('SELECT id, username, avatar, totp_secret FROM kr_users WHERE id = ?');
$st->execute([$userId]);
$row = $st->fetch();
if (!$row) {
    magic_fehler('Dieses Konto gibt es nicht mehr.');
}
if (!empty($row['totp_secret'])) {
    magic_fehler('Für dieses Konto ist die Zwei-Faktor-Anmeldung aktiv. Bitte melde dich mit Passwort und Code an.');
}

session_regenerate_id(true);
$_SESSION['discord_user'] = [
    'id'         => 'local_' . $row['id'],
    'name'       => $row['username'],
    'username'   => $row['username'],
    'avatar'     => $row['avatar'],
    'premium'    => 0,
    'decoration' => null,
];
$_SESSION['begruessung'] = (string)$row['username'];
header('Location: lobby.php');
exit;
