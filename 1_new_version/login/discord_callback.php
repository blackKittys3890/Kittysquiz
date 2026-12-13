<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
require_once '../../config.php';

if (empty($_GET['state']) || empty($_SESSION['oauth_state']) || $_GET['state'] !== $_SESSION['oauth_state']) {
    header('Location: ../index.php');
    exit;
} else {
    unset($_SESSION['oauth_state']);
}

$daten = [
    'code' => $_GET['code'],
    'client_id' => DISCORD_CLIENT_ID,
    'client_secret' => DISCORD_CLIENT_SECRET,
    'redirect_uri' => DISCORD_REDIRECT_URI_NEU,
    'grant_type' => 'authorization_code'
];

$discord_data = http_build_query($daten);
$ch = curl_init('https://discord.com/api/oauth2/token');

curl_setopt($ch, CURLOPT_POST, true); 
curl_setopt($ch, CURLOPT_POSTFIELDS, $discord_data);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$antwort = curl_exec($ch);
curl_close($ch);
$token = json_decode($antwort, true);
if (!isset($token['access_token'])) {
    header('Location: ../index.php');
    exit;
}

$ch2 = curl_init('https://discord.com/api/users/@me');
curl_setopt($ch2, CURLOPT_HTTPHEADER, ['Authorization: Bearer '. $token['access_token']]);
curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
$user_json = curl_exec($ch2);
curl_close($ch2);

$user = json_decode($user_json, true);

$_SESSION['user'] = $user;
header('Location: ../index.php');
exit;