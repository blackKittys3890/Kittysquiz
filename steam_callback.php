<?php
// Version 1.0
// Steam nutzt OpenID 2.0. Es gibt keine E-Mail, die fragt die Lobby ab.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('steam')) die('Steam-Login ist nicht eingerichtet.');

// Schutz gegen CSRF: der Wert steckt in der Rücksprung-Adresse
if (!isset($_GET['st'], $_SESSION['steam_state']) ||
    !hash_equals($_SESSION['steam_state'], (string)$_GET['st'])) {
    die('Ungültiger State. Bitte erneut anmelden.');
}
unset($_SESSION['steam_state']);

// Antwort bei Steam prüfen (check_authentication)
$pruefen = [];
foreach ($_GET as $k => $v) {
    if (str_starts_with($k, 'openid_')) $pruefen['openid.' . substr($k, 7)] = $v;
}
$pruefen['openid.mode'] = 'check_authentication';
$ch = curl_init('https://steamcommunity.com/openid/login');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query($pruefen),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
]);
$antwort = (string)curl_exec($ch);
curl_close($ch);
if (!str_contains($antwort, 'is_valid:true')) die('Steam konnte die Anmeldung nicht bestätigen.');

// Steam-ID aus der Identität lesen
if (!preg_match('~^https://steamcommunity\.com/openid/id/(\d{17})$~', (string)($_GET['openid_claimed_id'] ?? ''), $m)) {
    die('Steam-ID nicht gefunden.');
}
$steamId = $m[1];

// Name und Bild über die Steam-Web-API, falls ein Schlüssel eingetragen ist
$name = 'Steam-' . substr($steamId, -6);
$avatar = null;
if (defined('STEAM_API_KEY') && STEAM_API_KEY !== '') {
    $ch = curl_init('https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v2/?' . http_build_query([
        'key' => STEAM_API_KEY, 'steamids' => $steamId,
    ]));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $daten = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    $spieler = $daten['response']['players'][0] ?? null;
    if ($spieler) {
        $name = (string)($spieler['personaname'] ?? $name);
        $avatar = $spieler['avatarfull'] ?? null;
    }
}

// Verknüpfen statt anmelden (aus dem Profil heraus gestartet)
if (($_SESSION['link_mode'] ?? '') === 'steam' && !empty($_SESSION['discord_user'])) {
    unset($_SESSION['link_mode']);
    $_SESSION['profile_msg'] = auth_link_login('steam_' . $steamId, $avatar);
    header('Location: /profile/index.php');
    exit;
}
unset($_SESSION['link_mode']);

oauth_anmelden('steam_' . $steamId, $name, $avatar, '', false);
// Version 1.0
