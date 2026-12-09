<?php
// Version 1.0
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('twitch')) die('Twitch-Login ist nicht eingerichtet.');

if (!isset($_GET['state'], $_SESSION['twitch_state']) ||
    !hash_equals($_SESSION['twitch_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['twitch_state']);
if (!isset($_GET['code'])) die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');

$token = oauth_http('https://id.twitch.tv/oauth2/token', [
    CURLOPT_POST       => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'client_id'     => TWITCH_CLIENT_ID,
        'client_secret' => TWITCH_CLIENT_SECRET,
        'code'          => $_GET['code'],
        'grant_type'    => 'authorization_code',
        'redirect_uri'  => TWITCH_REDIRECT_URI,
    ]),
]);
if (empty($token['access_token'])) die('Token konnte nicht abgerufen werden.');

// Twitch verlangt zusätzlich die Client-ID als Header
$daten = oauth_http('https://api.twitch.tv/helix/users', [
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $token['access_token'],
        'Client-Id: ' . TWITCH_CLIENT_ID,
    ],
]);
$user = $daten['data'][0] ?? null;
if (empty($user['id'])) die('Benutzerdaten konnten nicht geladen werden.');

$name = (string)($user['display_name'] ?? ($user['login'] ?? 'Spieler'));
$avatar = !empty($user['profile_image_url']) ? (string)$user['profile_image_url'] : null;
$loginKey = 'twitch_' . $user['id'];

// Verknüpfen statt anmelden (aus dem Profil heraus gestartet)
if (($_SESSION['link_mode'] ?? '') === 'twitch' && !empty($_SESSION['discord_user'])) {
    unset($_SESSION['link_mode']);
    $_SESSION['profile_msg'] = auth_link_login($loginKey, $avatar);
    header('Location: /profile/index.php');
    exit;
}
unset($_SESSION['link_mode']);

// Twitch liefert die E-Mail nur mit Freigabe. Ohne bestätigten Nachweis wird sie nicht übernommen.
oauth_anmelden($loginKey, $name, $avatar, (string)($user['email'] ?? ''), false);
// Version 1.0
