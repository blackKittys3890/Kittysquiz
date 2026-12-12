<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/discord_rollen_lib.php';

function kittys_discord_beitreten(string $accessToken, string $userId): void
{
    if (!defined('DISCORD_GUILD_ID') || !defined('DISCORD_BOT_TOKEN')
        || DISCORD_GUILD_ID === '' || DISCORD_BOT_TOKEN === '') {
        return; 
    }
    $ch = curl_init('https://discord.com/api/guilds/' . DISCORD_GUILD_ID . '/members/' . $userId);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => 'PUT',
        CURLOPT_POSTFIELDS     => json_encode(['access_token' => $accessToken]),
        CURLOPT_HTTPHEADER     => ['Authorization: Bot ' . DISCORD_BOT_TOKEN, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
    ]);
    $antwort = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($code !== 201 && $code !== 204) {
        error_log('KittysQuiz Discord-Beitritt fuer ' . $userId . ': HTTP ' . $code . ' ' . substr((string)$antwort, 0, 200));
    }
}

if (!isset($_GET['state'], $_SESSION['oauth_state']) ||
    !hash_equals($_SESSION['oauth_state'], $_GET['state'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['oauth_state']);

if (!isset($_GET['code'])) {
    die('Kein Code erhalten. Die Anmeldung wurde evtl. abgebrochen.');
}

$ch = curl_init('https://discord.com/api/oauth2/token');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'client_id'     => DISCORD_CLIENT_ID,
        'client_secret' => DISCORD_CLIENT_SECRET,
        'grant_type'    => 'authorization_code',
        'code'          => $_GET['code'],
        'redirect_uri'  => DISCORD_REDIRECT_URI,
    ]),
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_RETURNTRANSFER => true,
]);
$tokenData = json_decode(curl_exec($ch), true);
curl_close($ch);

if (empty($tokenData['access_token'])) {
    die('Token konnte nicht abgerufen werden.');
}

$ch = curl_init('https://discord.com/api/users/@me');
curl_setopt_array($ch, [
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']],
    CURLOPT_RETURNTRANSFER => true,
]);
$discordUser = json_decode(curl_exec($ch), true);
curl_close($ch);

if (empty($discordUser['id'])) {
    die('Benutzerdaten konnten nicht geladen werden.');
}

if (str_contains((string)($tokenData['scope'] ?? ''), 'guilds.join')) {
    kittys_discord_beitreten($tokenData['access_token'], (string)$discordUser['id']);
}

$displayName = mb_substr($discordUser['global_name'] ?? $discordUser['username'], 0, 60);

$premium = (int)($discordUser['premium_type'] ?? 0);

$decorationAsset = $discordUser['avatar_decoration_data']['asset'] ?? null;
$decoration = $decorationAsset
    ? 'https://cdn.discordapp.com/avatar-decoration-presets/' . $decorationAsset . '.png'
    : null;

$loginKey = (string)$discordUser['id'];
$discordAvatarUrl = !empty($discordUser['avatar'])
    ? 'https://cdn.discordapp.com/avatars/' . $loginKey . '/' . $discordUser['avatar'] . '.png'
    : 'https://cdn.discordapp.com/embed/avatars/' . (((int)$loginKey >> 22) % 6) . '.png';

if (($_SESSION['link_mode'] ?? '') === 'discord' && !empty($_SESSION['discord_user'])) {
    unset($_SESSION['link_mode']);
    $_SESSION['profile_msg'] = auth_link_login($loginKey, $discordAvatarUrl);
    discord_rollen_sync((string)$_SESSION['discord_user']['id']);
    header('Location: /profile/index.php');
    exit;
}

session_regenerate_id(true);
$main = canonical_key($loginKey);
auth_save_provider_avatar($loginKey, $discordAvatarUrl);
$_SESSION['discord_user'] = [
    'id'         => $main,
    'name'       => $displayName,
    'username'   => $displayName,
    'avatar'     => $main === $loginKey ? ($discordUser['avatar'] ?? null) : $discordAvatarUrl,
    'premium'    => $premium,
    'decoration' => $decoration,
];

$_SESSION['discord_user'] = auth_apply_profile($_SESSION['discord_user']);
$_SESSION['begruessung'] = (string)($_SESSION['discord_user']['name'] ?? $_SESSION['discord_user']['username'] ?? '');

$key = $main;
auth_store_provider_email($key, (string)($discordUser['email'] ?? ''), !empty($discordUser['verified']));
discord_rollen_sync($key);

if (remember_wanted()) {
    remember_set($_SESSION['discord_user']);
}

$target = $_SESSION['after_login'] ?? 'lobby.php';
unset($_SESSION['after_login']);
header('Location: ' . $target);
exit;