<?php
// Version 1.1
// KI-Testspieler im Eingestuhlt-Modus. Das Testkonto antwortet auf die laufende Frage.
// Eingestuhlt-Antworten sind Zeichnungen. Die KI-Antwort wird als Striche (Segmente) geliefert, die der Browser
// live malt (ei_api action=draw), danach wird das fertige Bild abgeschickt (ei_api action=answer).
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once dirname(__DIR__, 2) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');
const KI_EI_LIMIT = 20;

// Einfache Strichschrift: jede Figur als Linienzüge in einem Raster von 0..1 (x nach rechts, y nach unten)
function ki_ei_glyphs(): array
{
    $O = [[0.2,0],[0.8,0],[1,0.2],[1,0.8],[0.8,1],[0.2,1],[0,0.8],[0,0.2],[0.2,0]];
    $P = [[0,1],[0,0],[0.8,0],[1,0.2],[1,0.4],[0.8,0.6],[0,0.6]];
    return [
        'A' => [[[0,1],[0.5,0],[1,1]], [[0.2,0.6],[0.8,0.6]]],
        'B' => [[[0,0],[0,1],[0.7,1],[0.9,0.85],[0.7,0.5],[0,0.5]], [[0.7,0.5],[0.95,0.25],[0.7,0],[0,0]]],
        'C' => [[[1,0.15],[0.8,0],[0.2,0],[0,0.2],[0,0.8],[0.2,1],[0.8,1],[1,0.85]]],
        'D' => [[[0,0],[0,1],[0.6,1],[1,0.7],[1,0.3],[0.6,0],[0,0]]],
        'E' => [[[1,0],[0,0],[0,1],[1,1]], [[0,0.5],[0.7,0.5]]],
        'F' => [[[1,0],[0,0],[0,1]], [[0,0.5],[0.7,0.5]]],
        'G' => [[[1,0.15],[0.8,0],[0.2,0],[0,0.2],[0,0.8],[0.2,1],[0.8,1],[1,0.8],[1,0.55],[0.6,0.55]]],
        'H' => [[[0,0],[0,1]], [[1,0],[1,1]], [[0,0.5],[1,0.5]]],
        'I' => [[[0.5,0],[0.5,1]], [[0.2,0],[0.8,0]], [[0.2,1],[0.8,1]]],
        'J' => [[[1,0],[1,0.8],[0.7,1],[0.3,1],[0,0.8]]],
        'K' => [[[0,0],[0,1]], [[1,0],[0,0.6]], [[0.3,0.4],[1,1]]],
        'L' => [[[0,0],[0,1],[1,1]]],
        'M' => [[[0,1],[0,0],[0.5,0.6],[1,0],[1,1]]],
        'N' => [[[0,1],[0,0],[1,1],[1,0]]],
        'O' => [$O],
        'P' => [$P],
        'Q' => [$O, [[0.6,0.7],[1,1]]],
        'R' => [$P, [[0.4,0.6],[1,1]]],
        'S' => [[[1,0.15],[0.8,0],[0.2,0],[0,0.2],[0.2,0.5],[0.8,0.5],[1,0.8],[0.8,1],[0.2,1],[0,0.85]]],
        'T' => [[[0,0],[1,0]], [[0.5,0],[0.5,1]]],
        'U' => [[[0,0],[0,0.8],[0.2,1],[0.8,1],[1,0.8],[1,0]]],
        'V' => [[[0,0],[0.5,1],[1,0]]],
        'W' => [[[0,0],[0.25,1],[0.5,0.4],[0.75,1],[1,0]]],
        'X' => [[[0,0],[1,1]], [[1,0],[0,1]]],
        'Y' => [[[0,0],[0.5,0.5],[1,0]], [[0.5,0.5],[0.5,1]]],
        'Z' => [[[0,0],[1,0],[0,1],[1,1]]],
        '0' => [$O],
        '1' => [[[0.3,0.2],[0.6,0],[0.6,1]], [[0.2,1],[1,1]]],
        '2' => [[[0,0.2],[0.2,0],[0.8,0],[1,0.2],[1,0.4],[0,1],[1,1]]],
        '3' => [[[0,0.1],[0.2,0],[0.8,0],[1,0.2],[0.8,0.5],[0.4,0.5]], [[0.8,0.5],[1,0.7],[0.8,1],[0.2,1],[0,0.9]]],
        '4' => [[[0.7,1],[0.7,0],[0,0.7],[1,0.7]]],
        '5' => [[[1,0],[0.1,0],[0,0.5],[0.8,0.45],[1,0.7],[0.8,1],[0,1]]],
        '6' => [[[0.9,0],[0.2,0.3],[0,0.6],[0.2,1],[0.8,1],[1,0.7],[0.8,0.5],[0,0.6]]],
        '7' => [[[0,0],[1,0],[0.4,1]]],
        '8' => [[[0.5,0.5],[0.1,0.3],[0.2,0],[0.8,0],[0.9,0.3],[0.5,0.5],[0.1,0.7],[0.2,1],[0.8,1],[0.9,0.7],[0.5,0.5]]],
        '9' => [[[0.1,0.4],[0.8,0.5],[1,0.2],[0.8,0],[0.2,0],[0,0.3],[0.2,0.5]], [[1,0.4],[0.9,1],[0.1,1]]],
        '.' => [[[0.45,0.9],[0.55,0.9],[0.55,1],[0.45,0.9]]],
        ',' => [[[0.5,0.85],[0.45,1.05]]],
        '-' => [[[0.2,0.5],[0.8,0.5]]],
        '+' => [[[0.5,0.2],[0.5,0.8]], [[0.1,0.5],[0.9,0.5]]],
        '=' => [[[0.1,0.35],[0.9,0.35]], [[0.1,0.65],[0.9,0.65]]],
        '/' => [[[1,0],[0,1]]],
        '?' => [[[0,0.2],[0.2,0],[0.8,0],[1,0.2],[0.5,0.6],[0.5,0.7]], [[0.5,0.9],[0.5,1]]],
        '!' => [[[0.5,0],[0.5,0.7]], [[0.5,0.9],[0.5,1]]],
    ];
}

// Antwort in Striche umsetzen: Zeilen à 16 Zeichen, bis 5 Zeilen. Koordinaten 0..1, Segmente [x0,y0,x1,y1,farbe]
function ki_ei_strokes(string $text): array
{
    $glyphs = ki_ei_glyphs();
    $t = strtoupper(str_replace(['Ä', 'Ö', 'Ü', 'ß', 'ä', 'ö', 'ü'], ['AE', 'OE', 'UE', 'SS', 'AE', 'OE', 'UE'], $text));
    $t = preg_replace('/[^A-Z0-9.,\-+=\/?! ]/', '', $t);
    $zeilen = array_slice(explode("\n", wordwrap($t, 16, "\n", true)), 0, 5);
    $farbe = '#1d4ed8';
    $segs = [];
    foreach ($zeilen as $li => $zeile) {
        $chars = str_split($zeile);
        foreach ($chars as $ci => $ch) {
            if (!isset($glyphs[$ch])) continue;
            $ox = 0.03 + $ci * 0.055 + (mt_rand(-3, 3) / 1000);
            $oy = 0.05 + $li * 0.19 + (mt_rand(-3, 3) / 1000);
            foreach ($glyphs[$ch] as $linie) {
                for ($k = 0; $k < count($linie) - 1; $k++) {
                    $a = $linie[$k];
                    $b = $linie[$k + 1];
                    $segs[] = [
                        round($ox + $a[0] * 0.05, 3), round($oy + $a[1] * 0.16, 3),
                        round($ox + $b[0] * 0.05, 3), round($oy + $b[1] * 0.16, 3),
                        $farbe,
                    ];
                }
            }
        }
    }
    return $segs;
}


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
$strokes = ki_ei_strokes($antwort);

// Die Antwort wird nicht hier gespeichert: der Browser malt die Striche und schickt danach das Bild
$_SESSION['ki_ei'][$code] = $used + 1;
ki_ei_out(200, ['ok' => true, 'image' => $bild, 'strokes' => $strokes, 'used' => $used + 1, 'limit' => KI_EI_LIMIT]);
