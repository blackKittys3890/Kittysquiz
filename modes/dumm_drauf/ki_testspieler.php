<?php
// Version 1.1
// KI-Testspieler bei "Hau drauf". Das Testkonto rät den Begriff anhand der offenen Tipps.
// Die Vermutung wird in kr_dd_ki gespeichert und nur dem Host angezeigt (GET ?show=1).
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once dirname(__DIR__, 2) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');
const KI_DD_LIMIT = 20;

function ki_dd_out(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$u = $_SESSION['discord_user'] ?? null;
if (!$u) ki_dd_out(401, ['ok' => false, 'error' => 'login']);
$me = (string)$u['id'];
$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$asKey = dev_act_as($code);
if ($asKey !== null) $me = $asKey;
if ($asKey === null && (!$u || empty($u['test']))) ki_dd_out(403, ['ok' => false, 'error' => 'Nur für Testkonten.']);
$st = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) ki_dd_out(404, ['ok' => false, 'error' => 'room']);
$rid = (int)$room['id'];

// Host liest die aktuelle Vermutung zum laufenden Begriff
if (isset($_GET['show'])) {
    if ((string)$room['host_id'] !== $me) ki_dd_out(200, ['ok' => true, 'guess' => null]);
    $g = db()->prepare('SELECT term_id, tip_level, phase FROM kr_dd_game WHERE room_id = ?');
    $g->execute([$rid]);
    $game = $g->fetch();
    if (!$game || $game['phase'] !== 'play') ki_dd_out(200, ['ok' => true, 'guess' => null]);
    $k = db()->prepare('SELECT guess FROM kr_dd_ki WHERE room_id = ? AND term_id = ? AND tip_level = ?');
    $k->execute([$rid, (int)$game['term_id'], (int)$game['tip_level']]);
    ki_dd_out(200, ['ok' => true, 'guess' => $k->fetchColumn() ?: null]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') ki_dd_out(405, ['ok' => false, 'error' => 'Nur POST.']);

$p = db()->prepare('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?');
$p->execute([$rid, $me]);
if (!$p->fetchColumn()) ki_dd_out(403, ['ok' => false, 'error' => 'Nicht im Raum.']);

$g = db()->prepare('SELECT term_id, tip_level, phase FROM kr_dd_game WHERE room_id = ?');
$g->execute([$rid]);
$game = $g->fetch();
if (!$game || $game['phase'] !== 'play' || empty($game['term_id'])) ki_dd_out(409, ['ok' => false, 'error' => 'noactive']);
$termId = (int)$game['term_id'];
$tipLevel = (int)$game['tip_level'];

$_SESSION['ki_dd'] = $_SESSION['ki_dd'] ?? [];
$used = (int)($_SESSION['ki_dd'][$code] ?? 0);
if ($used >= KI_DD_LIMIT) ki_dd_out(429, ['ok' => false, 'error' => 'Limit erreicht: ' . KI_DD_LIMIT . ' KI-Antworten pro Spiel.']);

$t = db()->prepare('SELECT word, tip1, tip2, tip3 FROM kr_dd_terms WHERE id = ?');
$t->execute([$termId]);
$term = $t->fetch();
if (!$term) ki_dd_out(400, ['ok' => false, 'error' => 'Begriff fehlt.']);
$tips = array_slice([$term['tip1'], $term['tip2'], $term['tip3']], 0, $tipLevel);
if (!$tips) ki_dd_out(409, ['ok' => false, 'error' => 'Noch kein Tipp offen.']);

$ov = ak_overview($me);
$provider = null;
foreach (AK_PROVIDERS as $pid => $_p) {
    if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
}
if ($provider === null) ki_dd_out(400, ['ok' => false, 'error' => 'Für dieses Testkonto ist kein KI-Schlüssel hinterlegt.']);
$key = ak_get($me, $provider);
if (!$key) ki_dd_out(400, ['ok' => false, 'error' => 'Der Schlüssel konnte nicht gelesen werden.']);

$hinweise = implode("\n", array_map(fn($i, $t) => 'Tipp ' . ($i + 1) . ': ' . $t, array_keys($tips), $tips));
try {
    $raw = ak_chat($provider, $key, 'Du rätst einen deutschen Begriff anhand von Hinweisen. Antworte nur mit dem geratenen Begriff, ohne Erklärung.', $hinweise);
} catch (Throwable $e) {
    ki_dd_out(502, ['ok' => false, 'error' => 'Die KI konnte nicht antworten: ' . $e->getMessage()]);
}
$guess = mb_substr(trim($raw), 0, 200);

db()->prepare('REPLACE INTO kr_dd_ki (room_id, term_id, tip_level, guess) VALUES (?, ?, ?, ?)')
    ->execute([$rid, $termId, $tipLevel, $guess]);
$_SESSION['ki_dd'][$code] = $used + 1;
ki_dd_out(200, ['ok' => true, 'guess' => $guess, 'used' => $used + 1, 'limit' => KI_DD_LIMIT]);
