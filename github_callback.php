<?php
// Version 1.0
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('github')) die('GitHub-Login ist nicht eingerichtet.');

if (!isset($_GET['state'], $_SESSION['github_state']) ||
    !hash_equals($_SESSION['github_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['github_state']);
if (!isset($_GET['code'])) die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');

$token = oauth_http('https://github.com/login/oauth/access_token', [
    CURLOPT_POST       => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'client_id'     => GITHUB_CLIENT_ID,
        'client_secret' => GITHUB_CLIENT_SECRET,
        'code'          => $_GET['code'],
        'redirect_uri'  => GITHUB_REDIRECT_URI,
    ]),
    CURLOPT_HTTPHEADER => ['Accept: application/json'],
]);
if (empty($token['access_token'])) die('Token konnte nicht abgerufen werden.');
$auth = ['Authorization: Bearer ' . $token['access_token'], 'User-Agent: KittysQuiz', 'Accept: application/vnd.github+json'];

$user = oauth_http('https://api.github.com/user', [CURLOPT_HTTPHEADER => $auth]);
if (empty($user['id'])) die('Benutzerdaten konnten nicht geladen werden.');

// Primäre, bestätigte E-Mail-Adresse holen (falls freigegeben)
$email = '';
$verifiziert = false;
$mails = oauth_http('https://api.github.com/user/emails', [CURLOPT_HTTPHEADER => $auth]);
if (is_array($mails)) {
    foreach ($mails as $m) {
        if (!empty($m['primary']) && !empty($m['verified'])) {
            $email = (string)$m['email'];
            $verifiziert = true;
            break;
        }
    }
}

$name = (string)($user['name'] ?? '') !== '' ? (string)$user['name'] : (string)($user['login'] ?? 'Spieler');
$avatar = $user['avatar_url'] ?? null;

// Verknüpfen statt anmelden (aus dem Profil heraus gestartet)
if (($_SESSION['link_mode'] ?? '') === 'github' && !empty($_SESSION['discord_user'])) {
    unset($_SESSION['link_mode']);
    $_SESSION['profile_msg'] = auth_link_login('github_' . $user['id'], $avatar);
    header('Location: /profile/index.php');
    exit;
}
unset($_SESSION['link_mode']);
oauth_anmelden('github_' . $user['id'], $name, $avatar, $email, $verifiziert);
// Version 1.0
