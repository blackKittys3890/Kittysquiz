<?php
// Version 1.0
// KI-Antwort für ein Testkonto im Punkte-Board. Der Schlüssel kommt vom Testkonto (oder vom Entwickler,
// wenn die Option aktiv ist). Nur Testkonten, nur Mitglieder des Raums, höchstens 20 Antworten pro Spiel.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');
const KI_TS_LIMIT = 20;

function ki_ts_fail(int $code, string $msg): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

$u = $_SESSION['discord_user'] ?? null;
if (!$u || empty($u['test'])) ki_ts_fail(403, 'Nur für Testkonten.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') ki_ts_fail(405, 'Nur POST.');

$me = (string)$u['id'];
$code = strtoupper(trim((string)($_POST['code'] ?? '')));
$question = trim((string)($_POST['question'] ?? ''));
if ($code === '' || $question === '' || mb_strlen($question) > 2000) ki_ts_fail(400, 'Ungültige Anfrage.');

// Testkonto muss im Raum sitzen
$st = db()->prepare('SELECT r.id FROM kr_rooms r JOIN kr_room_players p ON p.room_id = r.id WHERE r.code = ? AND p.discord_id = ?');
$st->execute([$code, $me]);
if (!$st->fetchColumn()) ki_ts_fail(403, 'Das Testkonto ist nicht in diesem Raum.');

// Obergrenze pro Spiel (pro Raum in der Sitzung gezählt)
$_SESSION['ki_ts'] = $_SESSION['ki_ts'] ?? [];
$used = (int)($_SESSION['ki_ts'][$code] ?? 0);
if ($used >= KI_TS_LIMIT) ki_ts_fail(429, 'Limit erreicht: ' . KI_TS_LIMIT . ' KI-Antworten pro Spiel.');

// Ersten KI-Anbieter nehmen, für den das Testkonto (oder der Entwickler) einen Schlüssel hat
$ov = ak_overview($me);
$provider = null;
foreach (AK_PROVIDERS as $pid => $p) {
    if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
}
if ($provider === null) ki_ts_fail(400, 'Für dieses Testkonto ist kein KI-Schlüssel hinterlegt.');
$key = ak_get($me, $provider);
if (!$key) ki_ts_fail(400, 'Der Schlüssel konnte nicht gelesen werden.');

$system = 'Du beantwortest eine Quizfrage auf Deutsch. Antworte nur mit der Antwort, höchstens ein kurzer Satz, ohne Erklärung.';
try {
    $raw = ak_chat($provider, $key, $system, 'Frage: ' . $question);
} catch (Throwable $e) {
    ki_ts_fail(502, 'Die KI konnte nicht antworten: ' . $e->getMessage());
}

$_SESSION['ki_ts'][$code] = $used + 1;
echo json_encode(['ok' => true, 'answer' => mb_substr(trim($raw), 0, 300), 'used' => $used + 1, 'limit' => KI_TS_LIMIT], JSON_UNESCAPED_UNICODE);
