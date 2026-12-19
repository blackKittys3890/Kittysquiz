<?php
// Version 1.0
// Brücke zwischen Webseite und Discord-Bot.
// Richtung Bot -> Webseite: api/bot.php (Bearer-Token BOT_API_TOKEN in config.php, nur serverseitig).
// Richtung Webseite -> Discord: bot_nachricht() schreibt mit dem Bot-Token in einen Kanal.
require_once __DIR__ . '/config.php';

function bot_api_bereit(): bool
{
    return defined('BOT_API_TOKEN') && BOT_API_TOKEN !== '';
}

// Nachricht in einen Discord-Kanal schreiben. Gibt true bei Erfolg zurück, Fehler landen im Server-Protokoll.
function bot_nachricht(string $kanalId, string $text): bool
{
    if (!defined('DISCORD_BOT_TOKEN') || DISCORD_BOT_TOKEN === '' || $kanalId === '' || !ctype_digit($kanalId)) {
        return false;
    }
    $ch = curl_init('https://discord.com/api/channels/' . $kanalId . '/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['content' => mb_substr($text, 0, 1900)], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Authorization: Bot ' . DISCORD_BOT_TOKEN, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
    ]);
    $antwort = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($code !== 200) {
        error_log('KittysQuiz Bot-Nachricht an ' . $kanalId . ': HTTP ' . $code . ' ' . substr((string)$antwort, 0, 200));
        return false;
    }
    return true;
}
