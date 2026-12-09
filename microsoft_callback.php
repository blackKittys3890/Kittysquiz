<?php
// Version 1.0
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('microsoft')) die('Microsoft-Login ist nicht eingerichtet.');

if (!isset($_GET['state'], $_SESSION['microsoft_state']) ||
    !hash_equals($_SESSION['microsoft_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['microsoft_state']);
if (!isset($_GET['code'])) die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');

$token = oauth_http('https://login.microsoftonline.com/common/oauth2/v2.0/token', [
    CURLOPT_POST       => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'client_id'     => MICROSOFT_CLIENT_ID,
        'client_secret' => MICROSOFT_CLIENT_SECRET,
        'code'          => $_GET['code'],
        'grant_type'    => 'authorization_code',
        'redirect_uri'  => MICROSOFT_REDIRECT_URI,
        'scope'         => 'openid profile email',
    ]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
]);
if (empty($token['access_token'])) die('Token konnte nicht abgerufen werden.');

// OpenID-Profil (sub ist die stabile Kennung je Anwendung)
$info = oauth_http('https://graph.microsoft.com/oidc/userinfo', [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
]);
if (empty($info['sub'])) die('Benutzerdaten konnten nicht geladen werden.');

// Microsoft bestätigt die Adresse nicht im Profil, deshalb als unbestätigt übernehmen
$email = (string)($info['email'] ?? '');
$name = (string)($info['name'] ?? ($info['preferred_username'] ?? 'Spieler'));
oauth_anmelden('microsoft_' . $info['sub'], $name, null, $email, false);
// Version 1.0
