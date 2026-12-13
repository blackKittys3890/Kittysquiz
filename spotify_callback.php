<?php
// Version 1.0
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('spotify')) die('Spotify-Login ist nicht eingerichtet.');

if (!isset($_GET['state'], $_SESSION['spotify_state']) ||
    !hash_equals($_SESSION['spotify_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['spotify_state']);
if (!isset($_GET['code'])) die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');

$token = oauth_http('https://accounts.spotify.com/api/token', [
    CURLOPT_POST       => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'grant_type'   => 'authorization_code',
        'code'         => $_GET['code'],
        'redirect_uri' => SPOTIFY_REDIRECT_URI,
    ]),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/x-www-form-urlencoded',
        'Authorization: Basic ' . base64_encode(SPOTIFY_CLIENT_ID . ':' . SPOTIFY_CLIENT_SECRET),
    ],
]);
if (empty($token['access_token'])) die('Token konnte nicht abgerufen werden.');

$user = oauth_http('https://api.spotify.com/v1/me', [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
]);
if (empty($user['id'])) die('Benutzerdaten konnten nicht geladen werden.');

$email = (string)($user['email'] ?? '');
$name = (string)($user['display_name'] ?? '') !== '' ? (string)$user['display_name'] : (string)$user['id'];
$avatar = $user['images'][0]['url'] ?? null;

// Verknüpfen statt anmelden (aus dem Profil heraus gestartet)
if (($_SESSION['link_mode'] ?? '') === 'spotify' && !empty($_SESSION['discord_user'])) {
    unset($_SESSION['link_mode']);
    $_SESSION['profile_msg'] = auth_link_login('spotify_' . $user['id'], $avatar);
    header('Location: /profile/index.php');
    exit;
}
unset($_SESSION['link_mode']);
oauth_anmelden('spotify_' . $user['id'], $name, $avatar, $email, false);
