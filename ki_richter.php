<?php
// Version 1.4
// KI-Richter: bewertet eine getippte Antwort gegen die hinterlegte Lösung.
// Nutzt den Schlüssel des Raum-Hosts (Standard-KI). Schnell: nur ein kurzer Aufruf, keine Erklärung.
require_once dirname(__DIR__, 1) . '/config.php';
require_once dirname(__DIR__, 1) . '/db.php';
require_once dirname(__DIR__, 1) . '/auth.php';
require_once dirname(__DIR__, 1) . '/api_keys_lib.php';

header('Content-Type: application/json; charset=utf-8');

// Protokoll: jede Bewertung mit Dauer, Anbieter und Ergebnis (logs/ki_richter.log)
function ki_richter_log(array $zeile): void
{
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!file_exists($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    $zeile['zeit'] = date('Y-m-d H:i:s');
    @file_put_contents($dir . '/ki_richter.log', json_encode($zeile, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}
$kr_start = microtime(true);

function ki_richter_out(int $code, array $data): void
{
    // Jede Abweisung (Fehler, fehlender Schlüssel, nicht im Raum) wird ebenfalls protokolliert
    if ($code !== 200) {
        ki_richter_log(['raum' => (string)($GLOBALS['code'] ?? ''), 'methode' => 'abgewiesen', 'status' => $code,
            'fehler' => (string)($data['error'] ?? ''), 'ms' => round((microtime(true) - $GLOBALS['kr_start']) * 1000)]);
    }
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
ki_richter_log(['raum' => $code, 'methode' => 'start', 'benutzer' => (string)$u['id'], 'frage' => $frage, 'antwort' => $antwort, 'loesung' => $loesung]);

// Nur Mitglieder des Raums dürfen bewerten lassen
$st = db()->prepare('SELECT r.host_id FROM kr_rooms r JOIN kr_room_players p ON p.room_id = r.id AND p.discord_id = ? WHERE r.code = ?');
$st->execute([(string)$u['id'], $code]);
$host = $st->fetchColumn();
if ($host === false) ki_richter_out(403, ['ok' => false, 'error' => 'Nicht im Raum.']);

// Schlüssel des Hosts (Standard-KI), in Testkonten ggf. über den Eigentümer
// Schnelle Anbieter zuerst (Groq ist meist am schnellsten, Claude am langsamsten)
const KR_SCHNELL_REIHE = ['groq', 'deepseek', 'openai', 'gemini', 'claude'];
$provider = null;
$ov = ak_overview((string)$host);
foreach (KR_SCHNELL_REIHE as $pid) {
    if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
}
if ($provider === null) {
    foreach (AK_PROVIDERS as $pid => $_p) {
        if (ak_is_ki_provider($pid) && isset($ov[$pid])) { $provider = $pid; break; }
    }
}
if ($provider === null) ki_richter_out(400, ['ok' => false, 'error' => 'Der Host hat keinen KI-Schlüssel hinterlegt.']);
$key = ak_get((string)$host, $provider);
if (!$key) ki_richter_out(400, ['ok' => false, 'error' => 'Der Schlüssel konnte nicht gelesen werden.']);

// Zahlwörter in Ziffern (acht -> 8), damit "acht" und "8" gleich gelten
const KR_ZAHLEN = [
    'null' => '0', 'eins' => '1', 'ein' => '1', 'eine' => '1', 'zwei' => '2', 'drei' => '3', 'vier' => '4',
    'fuenf' => '5', 'sechs' => '6', 'sieben' => '7', 'acht' => '8', 'neun' => '9', 'zehn' => '10',
    'elf' => '11', 'zwoelf' => '12', 'dreizehn' => '13', 'vierzehn' => '14', 'fuenfzehn' => '15',
    'sechzehn' => '16', 'siebzehn' => '17', 'achtzehn' => '18', 'neunzehn' => '19', 'zwanzig' => '20',
    'dreissig' => '30', 'vierzig' => '40', 'fuenfzig' => '50', 'sechzig' => '60', 'siebzig' => '70',
    'achtzig' => '80', 'neunzig' => '90', 'hundert' => '100', 'tausend' => '1000',
];

// Schneller Weg: stimmt die Antwort exakt mit einer Lösung überein (Groß-/Kleinschreibung und Satzzeichen egal), ohne KI
function ki_richter_norm(string $t): string
{
    $t = mb_strtolower(trim($t));
    $t = strtr($t, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    $t = preg_replace('/[^a-z0-9]+/', '', $t);
    return KR_ZAHLEN[$t] ?? $t;
}
$normAntwort = ki_richter_norm($antwort);
foreach (preg_split('/\s*(\/|;|\||,| oder )\s*/u', $loesung) as $teil) {
    $n = ki_richter_norm((string)$teil);
    if ($n !== '' && $n === $normAntwort) {
        ki_richter_log(['raum' => $code, 'methode' => 'exakt', 'anbieter' => '-', 'ms' => round((microtime(true) - $kr_start) * 1000), 'richtig' => true, 'antwort' => $antwort, 'loesung' => $loesung]);
        ki_richter_out(200, ['ok' => true, 'richtig' => true, 'grund' => 'Stimmt.']);
    }
}

$system = 'Du bewertest eine Quizantwort auf Deutsch. Vergleiche die Antwort mit der Lösung. '
    . 'Kleine Schreibfehler, Groß-/Kleinschreibung, Artikel und gleichbedeutende Formulierungen zählen als richtig. '
    . 'Antworte NUR mit JSON in dieser Form: {"richtig": true oder false, "grund": "höchstens ein kurzer Satz"}';
$user = "Frage: {$frage}\nLösung: {$loesung}\nAntwort: {$antwort}";

try {
    $extra = $provider === 'groq' ? ['reasoning_effort' => 'low'] : [];
    $raw = ak_chat($provider, $key, $system, $user, 60, $extra);
} catch (Throwable $e) {
    ki_richter_log(['raum' => $code, 'methode' => 'ki', 'anbieter' => $provider, 'ms' => round((microtime(true) - $kr_start) * 1000), 'fehler' => $e->getMessage(), 'antwort' => $antwort, 'loesung' => $loesung]);
    ki_richter_out(502, ['ok' => false, 'error' => 'Die KI konnte nicht bewerten: ' . $e->getMessage()]);
}
$json = null;
if (preg_match('/\{.*\}/s', $raw, $m)) $json = json_decode($m[0], true);
$richtig = is_array($json) && !empty($json['richtig']);
$grund = is_array($json) ? mb_substr((string)($json['grund'] ?? ''), 0, 200) : '';
ki_richter_log(['raum' => $code, 'methode' => 'ki', 'anbieter' => $provider, 'ms' => round((microtime(true) - $kr_start) * 1000), 'richtig' => $richtig, 'antwort' => $antwort, 'loesung' => $loesung, 'grund' => $grund]);
ki_richter_out(200, ['ok' => true, 'richtig' => $richtig, 'grund' => $grund]);

// Version 1.4
