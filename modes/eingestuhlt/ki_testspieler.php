<?php
// Version 1.0
// KI-Testspieler im Eingestuhlt-Modus. Das Testkonto antwortet auf die laufende Frage.
// Eingestuhlt-Antworten sind Zeichnungen: die KI-Textantwort wird als Bild (JPEG-Data-URL) gespeichert,
// genau wie eine handgemalte Antwort. Der Host bewertet sie wie jede andere.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once dirname(__DIR__, 2) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');
const KI_EI_LIMIT = 20;

function ki_ei_out(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Text auf ein Bild zeichnen (eingebaute GD-Schrift, Umlaute umschrieben)
function ki_ei_bild(string $text): string
{
    $t = str_replace(['ä', 'ö', 'ü', 'Ä', 'Ö', 'Ü', 'ß'], ['ae', 'oe', 'ue', 'Ae', 'Oe', 'Ue', 'ss'], $text);
    $t = preg_replace('/[^\x20-\x7E]/', '', $t);
    $zeilen = [];
    foreach (explode("\n", wordwrap($t, 44, "\n", true)) as $z) $zeilen[] = $z;
    $img = imagecreatetruecolor(800, 120 + 30 * count($zeilen));
    $weiss = imagecolorallocate($img, 255, 255, 255);
    $blau  = imagecolorallocate($img, 29, 78, 216);
    imagefilledrectangle($img, 0, 0, 800, imagesy($img), $weiss);
    $y = 40;
    foreach ($zeilen as $z) {
        imagestring($img, 5, 40, $y, $z, $blau);
        $y += 30;
    }
    ob_start();
    imagejpeg($img, null, 70);
    $raw = ob_get_clean();
    imagedestroy($img);
    return 'data:image/jpeg;base64,' . base64_encode($raw);
}

$u = $_SESSION['discord_user'] ?? null;
if (!$u) ki_ei_out(401, ['ok' => false, 'error' => 'login']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') ki_ei_out(405, ['ok' => false, 'error' => 'Nur POST.']);

$me = (string)$u['id'];
$code = strtoupper(trim((string)($_POST['code'] ?? '')));
$asKey = dev_act_as($code);
if ($asKey !== null) $me = $asKey;
if ($asKey === null && (!$u || empty($u['test']))) ki_ei_out(403, ['ok' => false, 'error' => 'Nur für Testkonten.']);
$st = db()->prepare('SELECT id FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$rid = (int)$st->fetchColumn();
if (!$rid) ki_ei_out(404, ['ok' => false, 'error' => 'room']);

// Mitglied und noch im Spiel?
$p = db()->prepare('SELECT 1 FROM kr_ei_players WHERE room_id = ? AND discord_id = ? AND `out` = 0');
$p->execute([$rid, $me]);
if (!$p->fetchColumn()) ki_ei_out(403, ['ok' => false, 'error' => 'out']);

$g = db()->prepare('SELECT phase, round_no, question_id, deadline > NOW() AS offen FROM kr_ei_game WHERE room_id = ?');
$g->execute([$rid]);
$game = $g->fetch();
if (!$game || $game['phase'] !== 'ask' || !(int)$game['offen'] || !$game['question_id']) {
    ki_ei_out(409, ['ok' => false, 'error' => 'noactive']);
}
$round = (int)$game['round_no'];

// Schon geantwortet?
$a = db()->prepare('SELECT 1 FROM kr_ei_answers WHERE room_id = ? AND round_no = ? AND discord_id = ?');
$a->execute([$rid, $round, $me]);
if ($a->fetchColumn()) ki_ei_out(200, ['ok' => true, 'skipped' => 'schon beantwortet']);

$_SESSION['ki_ei'] = $_SESSION['ki_ei'] ?? [];
$used = (int)($_SESSION['ki_ei'][$code] ?? 0);
if ($used >= KI_EI_LIMIT) ki_ei_out(429, ['ok' => false, 'error' => 'Limit erreicht: ' . KI_EI_LIMIT . ' KI-Antworten pro Spiel.']);

$qq = db()->prepare('SELECT question FROM kr_questions WHERE id = ?');
$qq->execute([(int)$game['question_id']]);
$question = (string)$qq->fetchColumn();
if ($question === '') ki_ei_out(400, ['ok' => false, 'error' => 'Frage fehlt.']);

$ov = ak_overview($me);
$provider = null;
foreach (AK_PROVIDERS as $pid => $_p) {
    if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
}
if ($provider === null) ki_ei_out(400, ['ok' => false, 'error' => 'Für dieses Testkonto ist kein KI-Schlüssel hinterlegt.']);
$key = ak_get($me, $provider);
if (!$key) ki_ei_out(400, ['ok' => false, 'error' => 'Der Schlüssel konnte nicht gelesen werden.']);

try {
    $raw = ak_chat($provider, $key, 'Du beantwortest eine Schulfrage auf Deutsch. Antworte nur mit der Antwort, möglichst kurz, ohne Erklärung.', 'Frage: ' . $question);
} catch (Throwable $e) {
    ki_ei_out(502, ['ok' => false, 'error' => 'Die KI konnte nicht antworten: ' . $e->getMessage()]);
}
$antwort = mb_substr(trim($raw), 0, 200);
$bild = ki_ei_bild($antwort);
if (strlen($bild) > 400000) ki_ei_out(500, ['ok' => false, 'error' => 'Bild zu groß.']);

db()->prepare('INSERT INTO kr_ei_answers (room_id, round_no, discord_id, answer) VALUES (?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE answer = VALUES(answer)')
    ->execute([$rid, $round, $me, $bild]);
$_SESSION['ki_ei'][$code] = $used + 1;
ki_ei_out(200, ['ok' => true, 'used' => $used + 1, 'limit' => KI_EI_LIMIT]);
