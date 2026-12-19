<?php
// Version 1.0
// Epic-Games-Login: Rückkehr von Epic. Ohne Einrichtung in config.php (EPIC_CLIENT_ID, EPIC_CLIENT_SECRET, EPIC_REDIRECT_URI) passiert nichts.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('epic')) die('Epic-Login ist nicht eingerichtet.');

if (!isset($_GET['state'], $_SESSION['epic_state']) ||
    !hash_equals($_SESSION['epic_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['epic_state']);
if (!isset($_GET['code'])) die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');

// Token-Austausch mit Basic-Auth (Client-ID:Secret), so verlangt es Epic
$token = oauth_http('https://api.epicgames.dev/epic/oauth/v2/token', [
    CURLOPT_POST       => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'grant_type'   => 'authorization_code',
        'code'         => $_GET['code'],
        'redirect_uri' => EPIC_REDIRECT_URI,
    ]),
    CURLOPT_USERPWD    => EPIC_CLIENT_ID . ':' . EPIC_CLIENT_SECRET,
    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
]);
if (empty($token['access_token'])) die('Token konnte nicht abgerufen werden.');

// Basisprofil (Scope basic_profile): Kennung (sub) und Anzeigename
$info = oauth_http('https://api.epicgames.dev/epic/oauth/v2/userInfo', [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
]);
if (empty($info['sub'])) die('Benutzerdaten konnten nicht geladen werden.');

$name = (string)($info['display_name'] ?? '') !== '' ? (string)$info['display_name'] : 'Epic-Spieler';

// Verknüpfen statt anmelden (aus dem Profil heraus gestartet)
if (($_SESSION['link_mode'] ?? '') === 'epic' && !empty($_SESSION['discord_user'])) {
    unset($_SESSION['link_mode']);
    $_SESSION['profile_msg'] = auth_link_login('epic_' . $info['sub'], null);
    header('Location: /profile/index.php');
    exit;
}
unset($_SESSION['link_mode']);
// Epic liefert mit dem Basis-Scope keine E-Mail
oauth_anmelden('epic_' . $info['sub'], $name, null, '', false);
