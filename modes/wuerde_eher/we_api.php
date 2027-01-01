<?php
// Version 1.1
// Wer würde eher…?: Schnittstelle für Status, Start, Abstimmen und Auswerten.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/we_lib.php';

header('Content-Type: application/json; charset=utf-8');
we_schema();

function we_fail(int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function we_ok(array $d = []): void {
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) we_fail(403, 'login');
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = we_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) we_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);

$mitglied = we_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$isHost && !$mitglied) we_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');
if ($aktion !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') we_fail(405, 'post');

// Anwesenheit auffrischen
we_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
we_q('INSERT IGNORE INTO kr_we_game (room_id) VALUES (?)', [$roomId]);

$g = we_q('SELECT * FROM kr_we_game WHERE room_id = ?', [$roomId])->fetch();
$aktive = we_spieler($roomId);
$aktivIds = array_map(fn($p) => (string)$p['discord_id'], $aktive);

// Abstimmende: alle aktiven Spieler, Bots eingeschlossen
$abstimmende = $aktivIds;
we_bots_tick($roomId, $aktivIds);

if ($aktion === 'start') {
    if (!$isHost) we_fail(403, 'host_only');
    if (!in_array($g['phase'], ['frage', 'auswertung'], true)) we_fail(409, 'running');
    if (count($abstimmende) < 3) we_fail(409, 'zu_wenige');
    $anzahl = count(we_fragen());
    $idx = random_int(0, $anzahl - 1);
    if ($anzahl > 1 && $idx === (int)$g['frage_idx']) $idx = ($idx + 1) % $anzahl;
    we_q("UPDATE kr_we_game SET phase = 'abstimmung', runde = runde + 1, frage_idx = ? WHERE room_id = ?", [$idx, $roomId]);
    we_ok();
}

if ($aktion === 'vote') {
    if ($g['phase'] !== 'abstimmung') we_fail(409, 'nicht_abstimmung');
    if (!in_array($me, $abstimmende, true)) we_fail(403, 'kein_abstimmender');
    $ziel = (string)($_POST['ziel'] ?? '');
    if ($ziel === '' || !in_array($ziel, $aktivIds, true)) we_fail(400, 'ziel');
    we_q('INSERT INTO kr_we_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
          ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$roomId, (int)$g['runde'], $me, $ziel]);
    // Alle Abstimmenden haben gewählt: automatisch auswerten
    $gewaehlt = (int)we_q('SELECT COUNT(DISTINCT waehler) FROM kr_we_stimmen WHERE room_id = ? AND runde = ? AND waehler IN (' . implode(',', array_fill(0, max(1, count($abstimmende)), '?')) . ')',
        array_merge([$roomId, (int)$g['runde']], $abstimmende ?: ['']))->fetchColumn();
    if ($abstimmende && $gewaehlt >= count($abstimmende)) {
        we_q("UPDATE kr_we_game SET phase = 'auswertung' WHERE room_id = ? AND phase = 'abstimmung'", [$roomId]);
    }
    we_ok();
}

if ($aktion === 'auswerten') {
    if (!$isHost) we_fail(403, 'host_only');
    if ($g['phase'] !== 'abstimmung') we_fail(409, 'nicht_abstimmung');
    we_q("UPDATE kr_we_game SET phase = 'auswertung' WHERE room_id = ?", [$roomId]);
    we_ok();
}

if ($aktion !== 'state') we_fail(400, 'action');

// ---------- Status ----------
$g = we_q('SELECT * FROM kr_we_game WHERE room_id = ?', [$roomId])->fetch();
$fragen = we_fragen();
$frage = ((int)$g['frage_idx'] >= 0 && (int)$g['frage_idx'] < count($fragen)) ? $fragen[(int)$g['frage_idx']] : null;

// Stimmen dieser Runde (nur Ziele, die noch aktiv sind)
$stimmen = [];
$meineStimme = null;
$abgestimmt = 0;
if ($g['phase'] !== 'frage') {
    foreach (we_q('SELECT waehler, ziel FROM kr_we_stimmen WHERE room_id = ? AND runde = ?', [$roomId, (int)$g['runde']])->fetchAll() as $s) {
        $stimmen[$s['ziel']] = ($stimmen[$s['ziel']] ?? 0) + 1;
        if ($s['waehler'] === $me) $meineStimme = $s['ziel'];
        if (in_array($s['waehler'], $abstimmende, true)) $abgestimmt++;
    }
}

$ergebnis = [];
if ($g['phase'] === 'auswertung') {
    $gesamt = array_sum($stimmen);
    foreach ($aktive as $p) {
        $id = (string)$p['discord_id'];
        $n = $stimmen[$id] ?? 0;
        $ergebnis[] = [
            'id' => $id,
            'name' => $p['username'] ?: 'Spieler',
            'stimmen' => $n,
            'prozent' => $gesamt > 0 ? round($n * 100 / $gesamt, 1) : 0,
        ];
    }
    usort($ergebnis, fn($a, $b) => $b['stimmen'] <=> $a['stimmen'] ?: strcmp($a['name'], $b['name']));
}

we_ok([
    'phase' => $g['phase'],
    'runde' => (int)$g['runde'],
    'frage' => $frage,
    'spieler' => array_map(fn($p) => [
        'id' => (string)$p['discord_id'],
        'name' => $p['username'] ?: 'Spieler',
        'eigene' => (string)$p['discord_id'] === $me,
    ], $aktive),
    'meineStimme' => $meineStimme,
    'abstimmende' => count($abstimmende),
    'abgestimmt' => $abgestimmt,
    'ich_darf_abstimmen' => in_array($me, $abstimmende, true),
    'ergebnis' => $ergebnis,
    'mindestens' => count($abstimmende) >= 3,
    'isHost' => $isHost,
]);
