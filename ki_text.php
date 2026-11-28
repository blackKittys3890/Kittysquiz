<?php
// Version 1.0
// KI-Moderation: formuliert einen kurzen Moderationssatz mit dem Schlüssel des Raum-Hosts.
// Nur Mitglieder des Raums. Bei Fehlern gibt es eine feste Ersatzzeile (der Browser spricht sie trotzdem).
require_once dirname(__DIR__, 1) . '/config.php';
require_once dirname(__DIR__, 1) . '/db.php';
require_once dirname(__DIR__, 1) . '/auth.php';
require_once dirname(__DIR__, 1) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');

function ki_text_out(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$u = $_SESSION['discord_user'] ?? null;
if (!$u) ki_text_out(401, ['ok' => false, 'error' => 'Nicht angemeldet.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') ki_text_out(405, ['ok' => false, 'error' => 'Nur POST.']);

$code = strtoupper(trim((string)($_POST['code'] ?? '')));
$anlass = trim((string)($_POST['kind'] ?? ''));
$kontext = mb_substr(trim((string)($_POST['context'] ?? '')), 0, 300);
$ersatz = (string)($_POST['fallback'] ?? 'Weiter geht es.');

$st = db()->prepare('SELECT r.host_id FROM kr_rooms r JOIN kr_room_players p ON p.room_id = r.id AND p.discord_id = ? WHERE r.code = ?');
$st->execute([(string)$u['id'], $code]);
$host = $st->fetchColumn();
if ($host === false) ki_text_out(403, ['ok' => false, 'error' => 'Nicht im Raum.']);

$provider = null;
$ov = ak_overview((string)$host);
foreach (AK_PROVIDERS as $pid => $_p) {
    if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
}
$key = $provider ? ak_get((string)$host, $provider) : null;
if (!$provider || !$key) ki_text_out(200, ['ok' => true, 'text' => $ersatz, 'fallback' => true]);

$system = 'Du bist die Moderation eines Quizspiels auf Deutsch. Schreibe EINEN kurzen, lockeren Satz (höchstens 20 Wörter). '
    . 'Keine Anführungszeichen, keine Erklärung, nur der Satz.';
try {
    $raw = trim(ak_chat($provider, $key, $system, "Anlass: {$anlass}\nKontext: {$kontext}"));
} catch (Throwable $e) {
    ki_text_out(200, ['ok' => true, 'text' => $ersatz, 'fallback' => true]);
}
$text = mb_substr(trim($raw, " \t\n\r\0\x0B\"'„“"), 0, 240);
ki_text_out(200, ['ok' => true, 'text' => $text !== '' ? $text : $ersatz, 'fallback' => false]);
