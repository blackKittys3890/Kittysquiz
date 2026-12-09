<?php
// Version 1.0
// Facebook-Anmeldung (Meta Graph API): Anmelden oder Verknüpfen aus dem Profil heraus.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('facebook')) die('Facebook-Login ist nicht eingerichtet.');

if (!isset($_GET['state'], $_SESSION['facebook_state']) ||
    !hash_equals($_SESSION['facebook_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['facebook_state']);
if (!isset($_GET['code'])) die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');

// Code gegen Token tauschen
$token = oauth_http('https://graph.facebook.com/v19.0/oauth/access_token?' . http_build_query([
    'client_id'     => FACEBOOK_APP_ID,
    'client_secret' => FACEBOOK_APP_SECRET,
    'redirect_uri'  => FACEBOOK_REDIRECT_URI,
    'code'          => $_GET['code'],
]));
if (empty($token['access_token'])) die('Token konnte nicht abgerufen werden.');

// Profil abrufen (E-Mail nur mit Freigabe)
$user = oauth_http('https://graph.facebook.com/v19.0/me?' . http_build_query([
    'fields'       => 'id,name,email,picture.type(large)',
    'access_token' => $token['access_token'],
]));
if (empty($user['id'])) die('Benutzerdaten konnten nicht geladen werden.');

$name = (string)($user['name'] ?? 'Spieler');
$avatar = !empty($user['picture']['data']['url']) ? (string)$user['picture']['data']['url'] : null;
$loginKey = 'facebook_' . $user['id'];

// Verknüpfen statt anmelden (aus dem Profil heraus gestartet)
if (($_SESSION['link_mode'] ?? '') === 'facebook' && !empty($_SESSION['discord_user'])) {
    unset($_SESSION['link_mode']);
    $_SESSION['profile_msg'] = auth_link_login($loginKey, $avatar);
    header('Location: /profile/index.php');
    exit;
}
unset($_SESSION['link_mode']);

// Facebook liefert die E-Mail nur mit Freigabe; ohne Nachweis wird sie nicht übernommen
oauth_anmelden($loginKey, $name, $avatar, (string)($user['email'] ?? ''), false);
