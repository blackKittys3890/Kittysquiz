<?php
// Version 1.3
// Startet die Verknüpfung eines weiteren Kontos (Discord oder Google) aus dem Profil heraus.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/oauth_anmeldung_lib.php';

if (empty($_SESSION['discord_user'])) { header('Location: /index.php'); exit; }

$provider = $_GET['provider'] ?? '';
if ($provider === 'discord') {
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;
    $_SESSION['link_mode'] = 'discord';
    header('Location: https://discord.com/oauth2/authorize?' . http_build_query([
        'client_id' => DISCORD_CLIENT_ID,
        'redirect_uri' => DISCORD_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'identify email',
        'state' => $state,
    ]));
    exit;
}
if ($provider === 'google') {
    $state = bin2hex(random_bytes(16));
    $_SESSION['google_state'] = $state;
    $_SESSION['link_mode'] = 'google';
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => GOOGLE_CLIENT_ID,
        'redirect_uri' => GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'openid profile email',
        'state' => $state,
        'prompt' => 'select_account',
    ]));
    exit;
}
if ($provider === 'github' && oauth_anbieter_aktiv('github')) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['github_state'] = $state;
    $_SESSION['link_mode'] = 'github';
    header('Location: https://github.com/login/oauth/authorize?' . http_build_query([
        'client_id' => GITHUB_CLIENT_ID,
        'redirect_uri' => GITHUB_REDIRECT_URI,
        'scope' => 'read:user user:email',
        'state' => $state,
    ]));
    exit;
}
if ($provider === 'tiktok' && oauth_anbieter_aktiv('tiktok')) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['tiktok_state'] = $state;
    $_SESSION['link_mode'] = 'tiktok';
    header('Location: https://www.tiktok.com/v2/auth/authorize/?' . http_build_query([
        'client_key' => TIKTOK_CLIENT_KEY,
        'redirect_uri' => TIKTOK_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'user.info.basic',
        'state' => $state,
    ]));
    exit;
}
if ($provider === 'spotify' && oauth_anbieter_aktiv('spotify')) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['spotify_state'] = $state;
    $_SESSION['link_mode'] = 'spotify';
    header('Location: https://accounts.spotify.com/authorize?' . http_build_query([
        'client_id' => SPOTIFY_CLIENT_ID,
        'redirect_uri' => SPOTIFY_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'user-read-private user-read-email',
        'state' => $state,
    ]));
    exit;
}
if ($provider === 'epic' && oauth_anbieter_aktiv('epic')) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['epic_state'] = $state;
    $_SESSION['link_mode'] = 'epic';
    header('Location: https://www.epicgames.com/id/authorize?' . http_build_query([
        'client_id' => EPIC_CLIENT_ID,
        'redirect_uri' => EPIC_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'basic_profile',
        'state' => $state,
    ]));
    exit;
}
if ($provider === 'facebook' && oauth_anbieter_aktiv('facebook')) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['facebook_state'] = $state;
    $_SESSION['link_mode'] = 'facebook';
    header('Location: https://www.facebook.com/v19.0/dialog/oauth?' . http_build_query([
        'client_id' => FACEBOOK_APP_ID,
        'redirect_uri' => FACEBOOK_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'email,public_profile',
        'state' => $state,
    ]));
    exit;
}
if ($provider === 'twitch' && oauth_anbieter_aktiv('twitch')) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['twitch_state'] = $state;
    $_SESSION['link_mode'] = 'twitch';
    header('Location: https://id.twitch.tv/oauth2/authorize?' . http_build_query([
        'client_id' => TWITCH_CLIENT_ID,
        'redirect_uri' => TWITCH_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'user:read:email',
        'state' => $state,
    ]));
    exit;
}
if ($provider === 'steam' && oauth_anbieter_aktiv('steam')) {
    // Steam-Anmeldung läuft über steam_login.php, der Callback erkennt den Verknüpfungsmodus
    $_SESSION['link_mode'] = 'steam';
    header('Location: /steam_login.php');
    exit;
}
if ($provider === 'vector') {
    // Vector hat keinen eigenen Link: die Seite zeigt das Widget und setzt den Verknüpfungsmodus
    header('Location: /profile/vector_link.php');
    exit;
}
header('Location: /profile/index.php');
exit;
// Version 1.2