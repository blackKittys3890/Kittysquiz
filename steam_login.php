<?php
// Version 1.0
// Startet die Steam-Anmeldung (OpenID 2.0) und leitet zu Steam weiter.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/oauth_anmeldung_lib.php';

if (!oauth_anbieter_aktiv('steam')) { header('Location: /index.php'); exit; }

$state = bin2hex(random_bytes(16));
$_SESSION['steam_state'] = $state;

$rueckkehr = STEAM_RETURN_URI . '?st=' . $state;
$realm = (string)parse_url(STEAM_RETURN_URI, PHP_URL_SCHEME) . '://' . (string)parse_url(STEAM_RETURN_URI, PHP_URL_HOST);

header('Location: https://steamcommunity.com/openid/login?' . http_build_query([
    'openid.ns'         => 'http://specs.openid.net/auth/2.0',
    'openid.mode'       => 'checkid_setup',
    'openid.return_to'  => $rueckkehr,
    'openid.realm'      => $realm,
    'openid.identity'   => 'http://specs.openid.net/auth/2.0/identifier_select',
    'openid.claimed_id' => 'http://specs.openid.net/auth/2.0/identifier_select',
]));
exit;
// Version 1.0
