<?php
// Version 1.0
// KI-Antwort für ein Testkonto im Quiz. Gibt die Nummer der gewählten Option (0 bis 3) zurück.
// Der Schlüssel kommt vom Testkonto (oder vom Entwickler, wenn die Option aktiv ist).
// Nur Testkonten, nur Mitglieder des Raums, höchstens 20 Antworten pro Spiel.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once dirname(__DIR__, 2) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');
const KI_QZ_LIMIT = 20;

function ki_qz_fail(int $code, string $msg): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

$u = $_SESSION['discord_user'] ?? null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST') ki_qz_fail(405, 'Nur POST.');

$me = (string)$u['id'];
$code = strtoupper(trim((string)($_POST['code'] ?? '')));
$asKey = dev_act_as($code);
if ($asKey !== null) $me = $asKey;
if ($asKey === null && (!$u || empty($u['test']))) ki_qz_fail(403, 'Nur für Testkonten.');
$question = trim((string)($_POST['question'] ?? ''));
$options = json_decode((string)($_POST['options'] ?? ''), true);
if ($code === '' || $question === '' || mb_strlen($question) > 2000 || !is_array($options) || count($options) !== 4) {
    ki_qz_fail(400, 'Ungültige Anfrage.');
}

$st = db()->prepare('SELECT r.id FROM kr_rooms r JOIN kr_room_players p ON p.room_id = r.id WHERE r.code = ? AND p.discord_id = ?');
$st->execute([$code, $me]);
if (!$st->fetchColumn()) ki_qz_fail(403, 'Das Testkonto ist nicht in diesem Raum.');

$_SESSION['ki_qz'] = $_SESSION['ki_qz'] ?? [];
$used = (int)($_SESSION['ki_qz'][$code] ?? 0);
if ($used >= KI_QZ_LIMIT) ki_qz_fail(429, 'Limit erreicht: ' . KI_QZ_LIMIT . ' KI-Antworten pro Spiel.');

$ov = ak_overview($me);
$provider = null;
foreach (AK_PROVIDERS as $pid => $p) {
    if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
}
if ($provider === null) ki_qz_fail(400, 'Für dieses Testkonto ist kein KI-Schlüssel hinterlegt.');
$key = ak_get($me, $provider);
if (!$key) ki_qz_fail(400, 'Der Schlüssel konnte nicht gelesen werden.');

$lines = [];
foreach (array_values($options) as $i => $o) {
    $lines[] = $i . ': ' . mb_substr((string)$o, 0, 300);
}
$system = 'Du beantwortest eine Quizfrage auf Deutsch. Antworte nur mit der Nummer der richtigen Option (0, 1, 2 oder 3), sonst nichts.';
try {
    $raw = ak_chat($provider, $key, $system, "Frage: $question\nOptionen:\n" . implode("\n", $lines));
} catch (Throwable $e) {
    ki_qz_fail(502, 'Die KI konnte nicht antworten: ' . $e->getMessage());
}

if (!preg_match('/[0-3]/', (string)$raw, $m)) ki_qz_fail(502, 'Die KI-Antwort war keine gültige Option.');
$_SESSION['ki_qz'][$code] = $used + 1;
echo json_encode(['ok' => true, 'choice' => (int)$m[0], 'used' => $used + 1, 'limit' => KI_QZ_LIMIT], JSON_UNESCAPED_UNICODE);
