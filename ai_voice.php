<?php
// Version 1.0
// Spricht einen Text mit ElevenLabs (Standardstimme) und liefert die Audiodatei (MP3).
// Nur der Host des Raums. Der Schlüssel kommt aus den eigenen Schlüsseln des Hosts (Anbieter elevenlabs).
// Die Wiedergabe in den Raum passiert im Browser des Hosts über LiveKit (js/ai_voice.js).
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/api_keys_lib.php';

// Standardstimme von ElevenLabs („Rachel“). Im eigenen ElevenLabs-Konto prüfen oder hier eine andere ID eintragen.
const AI_VOICE_ID = '21m00Tcm4TlvDq8ikWAM';
const AI_VOICE_MAX_ZEICHEN = 400;

function ai_voice_fail(int $code, string $msg): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

$u = $_SESSION['discord_user'] ?? null;
if (!$u) ai_voice_fail(401, 'Nicht angemeldet.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') ai_voice_fail(405, 'Nur POST.');

$me = (string)$u['id'];
$code = strtoupper(trim((string)($_POST['code'] ?? '')));
$text = trim((string)($_POST['text'] ?? ''));
if ($text === '') ai_voice_fail(400, 'Kein Text.');
$text = mb_substr($text, 0, AI_VOICE_MAX_ZEICHEN);

$st = db()->prepare('SELECT host_id FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$host = $st->fetchColumn();
if ($host === false || (string)$host !== $me) ai_voice_fail(403, 'Nur der Host spricht.');

$key = ak_get($me, 'elevenlabs');
if (!$key) ai_voice_fail(400, 'Kein ElevenLabs-Schlüssel hinterlegt.');

$ch = curl_init('https://api.elevenlabs.io/v1/text-to-speech/' . AI_VOICE_ID . '?output_format=mp3_44100_128');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode(['text' => $text, 'model_id' => 'eleven_multilingual_v2'], JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'xi-api-key: ' . $key, 'Accept: audio/mpeg'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 60,
]);
$raw = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($raw === false) ai_voice_fail(502, 'Keine Verbindung zu ElevenLabs.');
if ($http >= 400) {
    $j = json_decode((string)$raw, true);
    $m = $j['detail']['message'] ?? $j['detail'] ?? 'Unbekannter Fehler';
    ai_voice_fail(502, 'ElevenLabs: ' . (is_string($m) ? mb_substr($m, 0, 200) : 'Fehler'));
}

header('Content-Type: audio/mpeg');
header('Cache-Control: no-store');
echo $raw;
