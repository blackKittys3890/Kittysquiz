<?php
// Version 1.0
// Schnittstelle für den Discord-Bot. Antwortet nur mit gültigem Bearer-Token (BOT_API_TOKEN).
// Gibt nur Angaben zurück, die der Bot für seine Befehle braucht. Keine E-Mail-Adressen, keine Geheimnisse.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/rate_lib.php';
require_once dirname(__DIR__) . '/coins_lib.php';
require_once dirname(__DIR__) . '/discord_bot_lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function bot_antwort(int $code, array $daten): void
{
    http_response_code($code);
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!bot_api_bereit()) bot_antwort(503, ['fehler' => 'nicht_konfiguriert']);

$kopf = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = str_starts_with($kopf, 'Bearer ') ? substr($kopf, 7) : '';
if ($token === '' || !hash_equals(BOT_API_TOKEN, $token)) {
    bot_antwort(401, ['fehler' => 'nicht_berechtigt']);
}
if (!rate_hit('botapi', 120, 60)) bot_antwort(429, ['fehler' => 'zu_viele_anfragen']);

$aktion = (string)($_REQUEST['aktion'] ?? '');

if ($aktion === 'status') {
    // Zu einer Discord-Kennung: ist das Konto verknüpft, Coins, Pass-Stufe und Anzahl Erfolge
    $discordId = (string)($_REQUEST['discord_id'] ?? '');
    if (!ctype_digit($discordId)) bot_antwort(400, ['fehler' => 'ungueltige_kennung']);
    $st = db()->prepare('SELECT profile_key FROM kr_links WHERE login_key = ? UNION SELECT user_key FROM kr_profiles WHERE user_key = ? LIMIT 1');
    $st->execute([$discordId, $discordId]);
    $profil = $st->fetchColumn();
    if (!$profil) bot_antwort(200, ['verknuepft' => false]);
    $profil = (string)$profil;
    $erfolge = db()->prepare('SELECT COUNT(*) FROM kr_achievements WHERE user_key = ?');
    $erfolge->execute([$profil]);
    bot_antwort(200, [
        'verknuepft' => true,
        'coins' => coins_stand($profil),
        'pass_stufe' => pass_stufe($profil),
        'erfolge' => (int)$erfolge->fetchColumn(),
    ]);
}

bot_antwort(400, ['fehler' => 'unbekannte_aktion']);
