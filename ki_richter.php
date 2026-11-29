<?php
// Version 1.1
// KI-Richter: bewertet eine getippte Antwort gegen die hinterlegte Lösung.
// Nutzt den Schlüssel des Raum-Hosts (Standard-KI). Schnell: nur ein kurzer Aufruf, keine Erklärung.
require_once dirname(__DIR__, 1) . '/config.php';
require_once dirname(__DIR__, 1) . '/db.php';
require_once dirname(__DIR__, 1) . '/auth.php';
require_once dirname(__DIR__, 1) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');

function ki_richter_out(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$u = $_SESSION['discord_user'] ?? null;
if (!$u) ki_richter_out(401, ['ok' => false, 'error' => 'Nicht angemeldet.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') ki_richter_out(405, ['ok' => false, 'error' => 'Nur POST.']);

$code = strtoupper(trim((string)($_POST['code'] ?? '')));
$frage = trim((string)($_POST['question'] ?? ''));
$loesung = trim((string)($_POST['solution'] ?? ''));
$antwort = trim((string)($_POST['answer'] ?? ''));
if ($frage === '' || $loesung === '') ki_richter_out(400, ['ok' => false, 'error' => 'Frage oder Lösung fehlt.']);
if ($antwort === '') ki_richter_out(200, ['ok' => true, 'richtig' => false, 'grund' => 'Keine Antwort.']);
$antwort = mb_substr($antwort, 0, 200);

// Nur Mitglieder des Raums dürfen bewerten lassen
$st = db()->prepare('SELECT r.host_id FROM kr_rooms r JOIN kr_room_players p ON p.room_id = r.id AND p.discord_id = ? WHERE r.code = ?');
$st->execute([(string)$u['id'], $code]);
$host = $st->fetchColumn();
if ($host === false) ki_richter_out(403, ['ok' => false, 'error' => 'Nicht im Raum.']);

// Schlüssel des Hosts (Standard-KI), in Testkonten ggf. über den Eigentümer
$provider = null;
$ov = ak_overview((string)$host);
foreach (AK_PROVIDERS as $pid => $_p) {
    if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
}
if ($provider === null) ki_richter_out(400, ['ok' => false, 'error' => 'Der Host hat keinen KI-Schlüssel hinterlegt.']);
$key = ak_get((string)$host, $provider);
if (!$key) ki_richter_out(400, ['ok' => false, 'error' => 'Der Schlüssel konnte nicht gelesen werden.']);

// Schneller Weg: stimmt die Antwort exakt mit einer Lösung überein (Groß-/Kleinschreibung und Satzzeichen egal), ohne KI
function ki_richter_norm(string $t): string
{
    $t = mb_strtolower(trim($t));
    $t = strtr($t, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    return preg_replace('/[^a-z0-9]+/', '', $t);
}
$normAntwort = ki_richter_norm($antwort);
foreach (preg_split('/\s*(\/|;|\||,| oder )\s*/u', $loesung) as $teil) {
    $n = ki_richter_norm((string)$teil);
    if ($n !== '' && $n === $normAntwort) ki_richter_out(200, ['ok' => true, 'richtig' => true, 'grund' => 'Stimmt.']);
}

$system = 'Du bewertest eine Quizantwort auf Deutsch. Vergleiche die Antwort mit der Lösung. '
    . 'Kleine Schreibfehler, Groß-/Kleinschreibung, Artikel und gleichbedeutende Formulierungen zählen als richtig. '
    . 'Antworte NUR mit JSON in dieser Form: {"richtig": true oder false, "grund": "höchstens ein kurzer Satz"}';
$user = "Frage: {$frage}\nLösung: {$loesung}\nAntwort: {$antwort}";

try {
    $raw = ak_chat($provider, $key, $system, $user, 60);
} catch (Throwable $e) {
    ki_richter_out(502, ['ok' => false, 'error' => 'Die KI konnte nicht bewerten: ' . $e->getMessage()]);
}
$json = null;
if (preg_match('/\{.*\}/s', $raw, $m)) $json = json_decode($m[0], true);
$richtig = is_array($json) && !empty($json['richtig']);
$grund = is_array($json) ? mb_substr((string)($json['grund'] ?? ''), 0, 200) : '';
ki_richter_out(200, ['ok' => true, 'richtig' => $richtig, 'grund' => $grund]);

// Version 1.1
