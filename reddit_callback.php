<?php
// Version 1.0
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('reddit')) die('Reddit-Login ist nicht eingerichtet.');

if (!isset($_GET['state'], $_SESSION['reddit_state']) ||
    !hash_equals($_SESSION['reddit_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['reddit_state']);
if (!isset($_GET['code'])) die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');

// Reddit verlangt Basis-Authentifizierung und einen eigenen User-Agent
$token = oauth_http('https://www.reddit.com/api/v1/access_token', [
    CURLOPT_POST       => true,
    CURLOPT_USERPWD    => REDDIT_CLIENT_ID . ':' . REDDIT_CLIENT_SECRET,
    CURLOPT_POSTFIELDS => http_build_query([
        'grant_type'   => 'authorization_code',
        'code'         => $_GET['code'],
        'redirect_uri' => REDDIT_REDIRECT_URI,
    ]),
    CURLOPT_USERAGENT  => 'KittysQuiz/1.0 (kittysquiz.app)',
]);
if (empty($token['access_token'])) die('Token konnte nicht abgerufen werden.');

$info = oauth_http('https://oauth.reddit.com/api/v1/me', [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
    CURLOPT_USERAGENT  => 'KittysQuiz/1.0 (kittysquiz.app)',
]);
if (empty($info['id'])) die('Benutzerdaten konnten nicht geladen werden.');

// Der Scope "identity" liefert keine E-Mail, die fragt die Lobby ab
$avatar = !empty($info['icon_img']) ? html_entity_decode((string)$info['icon_img']) : null;
oauth_anmelden('reddit_' . $info['id'], (string)($info['name'] ?? 'Spieler'), $avatar, '', false);
// Version 1.0
