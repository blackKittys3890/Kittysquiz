<?php
// Version 1.0
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('tiktok')) die('TikTok-Login ist nicht eingerichtet.');

if (!isset($_GET['state'], $_SESSION['tiktok_state']) ||
    !hash_equals($_SESSION['tiktok_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['tiktok_state']);
if (!isset($_GET['code'])) die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');

$token = oauth_http('https://open.tiktokapis.com/v2/oauth/token/', [
    CURLOPT_POST       => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'client_key'    => TIKTOK_CLIENT_KEY,
        'client_secret' => TIKTOK_CLIENT_SECRET,
        'code'          => $_GET['code'],
        'grant_type'    => 'authorization_code',
        'redirect_uri'  => TIKTOK_REDIRECT_URI,
    ]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
]);
if (empty($token['access_token'])) die('Token konnte nicht abgerufen werden.');

$info = oauth_http('https://open.tiktokapis.com/v2/user/info/?fields=open_id,display_name,avatar_url', [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
]);
$user = $info['data']['user'] ?? null;
if (empty($user['open_id'])) die('Benutzerdaten konnten nicht geladen werden.');

$name = (string)($user['display_name'] ?? '') !== '' ? (string)$user['display_name'] : 'TikTok-Spieler';
$avatar = $user['avatar_url'] ?? null;

// Verknüpfen statt anmelden (aus dem Profil heraus gestartet)
if (($_SESSION['link_mode'] ?? '') === 'tiktok' && !empty($_SESSION['discord_user'])) {
    unset($_SESSION['link_mode']);
    $_SESSION['profile_msg'] = auth_link_login('tiktok_' . $user['open_id'], $avatar);
    header('Location: /profile/index.php');
    exit;
}
unset($_SESSION['link_mode']);
// TikTok liefert mit dem Basis-Scope keine E-Mail
oauth_anmelden('tiktok_' . $user['open_id'], $name, $avatar, '', false);
