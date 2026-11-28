<?php
// Version 1.1
// KI-Antwort für ein Testkonto im Herzen-Modus. Nur wenn das Testkonto gerade an der Reihe ist (phase asking).
// Die Antwort sieht nur der Host (show=1). Die Bewertung macht der Host wie bei jedem Spieler.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once dirname(__DIR__, 2) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');
const KI_HZ_LIMIT = 20;

function ki_hz_out(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$u = $_SESSION['discord_user'] ?? null;
if (!$u) ki_hz_out(403, ['ok' => false, 'error' => 'Nicht angemeldet.']);
$me = (string)$u['id'];
$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$asKey = dev_act_as($code);
if ($asKey !== null) $me = $asKey;
if ($asKey === null && (!$u || empty($u['test']))) ki_hz_out(403, ['ok' => false, 'error' => 'Nur für Testkonten.']);

$st = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) ki_hz_out(404, ['ok' => false, 'error' => 'Raum nicht gefunden.']);
$rid = (int)$room['id'];

// Host sieht die Antwort zur aktuellen Frage
if (isset($_GET['show'])) {
    if ((string)$room['host_id'] !== $me) ki_hz_out(200, ['ok' => true, 'answer' => null]);
    $g = db()->prepare('SELECT question_id FROM kr_hearts_game WHERE room_id = ?');
    $g->execute([$rid]);
    $qid = (int)$g->fetchColumn();
    $a = db()->prepare('SELECT answer FROM kr_ki_answers WHERE room_id = ? AND question_id = ?');
    $a->execute([$rid, $qid]);
    ki_hz_out(200, ['ok' => true, 'answer' => $a->fetchColumn() ?: null]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') ki_hz_out(405, ['ok' => false, 'error' => 'Nur POST.']);

$g = db()->prepare('SELECT phase, current_player, question_id FROM kr_hearts_game WHERE room_id = ?');
$g->execute([$rid]);
$game = $g->fetch();
if (!$game || $game['phase'] !== 'asking' || (string)$game['current_player'] !== $me || !$game['question_id']) {
    ki_hz_out(409, ['ok' => false, 'error' => 'Gerade nicht an der Reihe.']);
}

$_SESSION['ki_hz'] = $_SESSION['ki_hz'] ?? [];
$used = (int)($_SESSION['ki_hz'][$code] ?? 0);
if ($used >= KI_HZ_LIMIT) ki_hz_out(429, ['ok' => false, 'error' => 'Limit erreicht: ' . KI_HZ_LIMIT . ' KI-Antworten pro Spiel.']);

$qq = db()->prepare('SELECT question FROM kr_questions WHERE id = ?');
$qq->execute([(int)$game['question_id']]);
$question = (string)$qq->fetchColumn();
if ($question === '') ki_hz_out(400, ['ok' => false, 'error' => 'Frage fehlt.']);

$ov = ak_overview($me);
$provider = null;
foreach (AK_PROVIDERS as $pid => $p) {
    if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
}
if ($provider === null) ki_hz_out(400, ['ok' => false, 'error' => 'Für dieses Testkonto ist kein KI-Schlüssel hinterlegt.']);
$key = ak_get($me, $provider);
if (!$key) ki_hz_out(400, ['ok' => false, 'error' => 'Der Schlüssel konnte nicht gelesen werden.']);

try {
    $raw = ak_chat($provider, $key, 'Du beantwortest eine Quizfrage auf Deutsch. Antworte nur mit der Antwort, höchstens ein kurzer Satz, ohne Erklärung.', 'Frage: ' . $question);
} catch (Throwable $e) {
    ki_hz_out(502, ['ok' => false, 'error' => 'Die KI konnte nicht antworten: ' . $e->getMessage()]);
}
$answer = mb_substr(trim($raw), 0, 300);

db()->prepare('REPLACE INTO kr_ki_answers (room_id, question_id, answer) VALUES (?, ?, ?)')
    ->execute([$rid, (int)$game['question_id'], $answer]);
$_SESSION['ki_hz'][$code] = $used + 1;
ki_hz_out(200, ['ok' => true, 'answer' => $answer]);
