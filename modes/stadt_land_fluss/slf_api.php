<?php
// Version 1.1
// Stadt Land Fluss: Schnittstelle für Status, Start, Antworten, Stopp, Abstimmung und Auswertung.
// TEMPORÄR (Fehlersuche): mit ?debug=1 wird der echte PHP-Fehler als Text ausgegeben. Danach wieder entfernen.
if (($_GET['debug'] ?? '') === '1') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
    set_exception_handler(function ($e) {
        echo 'EXCEPTION: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine();
    });
    register_shutdown_function(function () {
        $e = error_get_last();
        if ($e) echo "\nFATAL: " . $e['message'] . ' in ' . $e['file'] . ':' . $e['line'];
    });
}
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/slf_lib.php';

header('Content-Type: application/json; charset=utf-8');
slf_schema(); // Tabelle für Themen-Vorschläge wird bei Bedarf angelegt

function slf_fail(int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function slf_ok(array $d = []): void {
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) slf_fail(403, 'login');
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = slf_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) slf_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = (string)$room['host_id'] === $me;

$mitglied = slf_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$isHost && !$mitglied) slf_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');

// Anwesenheit bei jedem Abruf auffrischen (sonst gilt man nach 10 Sekunden als weg)
slf_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
if ($aktion !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') slf_fail(405, 'post');

// Ablauf des Nachlaufs von selbst auslösen: Danach ist die Abstimmung offen
slf_game($roomId);
slf_q("UPDATE kr_slf_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'stopp' AND ende_am <= NOW()", [$roomId]);

// Sind alle anwesenden Spieler fertig mit Abstimmen, wird automatisch ausgewertet
$pruefe = slf_game($roomId);
if ($pruefe['phase'] === 'abstimmung' && slf_alle_gestimmt($roomId, (int)$pruefe['runde'])) {
    slf_abschliessen($roomId);
}

$g = slf_game($roomId);
$phase = $g['phase'];
$runde = (int)$g['runde'];
$kategorien = slf_kategorien($g);

if ($aktion === 'start') {
    if (!$isHost) slf_fail(403, 'host_only');
    if (!in_array($phase, ['lobby', 'auswertung'], true)) slf_fail(409, 'running');

    // Kategorien: Liste (JSON-Array oder Zeilen), 1 bis 12 Stück, je höchstens 30 Zeichen
    $kat = slf_kat_parsen((string)($_POST['kategorien'] ?? ''));
    if (count($kat) < 1) slf_fail(400, 'kategorien');
    if (count($kat) > SLF_MAX_KAT) slf_fail(400, 'zu_viele_kategorien');

    $buchstabe = SLF_BUCHSTABEN[random_int(0, strlen(SLF_BUCHSTABEN) - 1)];
    slf_q("UPDATE kr_slf_game SET phase = 'schreiben', runde = runde + 1, buchstabe = ?, kategorien = ?,
           stopp_am = NULL, ende_am = NULL WHERE room_id = ?",
        [$buchstabe, json_encode($kat, JSON_UNESCAPED_UNICODE), $roomId]);
    slf_ok();
}

if ($aktion === 'antwort') {
    if (!$mitglied && !$isHost) slf_fail(403, 'not_member');
    if (!in_array($phase, ['schreiben', 'stopp'], true)) slf_fail(409, 'zu_spaet');
    $daten = json_decode((string)($_POST['antworten'] ?? '{}'), true);
    if (!is_array($daten)) slf_fail(400, 'input');
    foreach ($daten as $idx => $text) {
        $idx = (int)$idx;
        if ($idx < 0 || $idx >= count($kategorien)) continue;
        $text = trim(mb_substr(trim((string)$text), 0, SLF_MAX_LEN, 'UTF-8'));
        if ($text === '') {
            slf_q('DELETE FROM kr_slf_antworten WHERE room_id = ? AND runde = ? AND discord_id = ? AND kat_index = ?',
                [$roomId, $runde, $me, $idx]);
        } else {
            slf_q('INSERT INTO kr_slf_antworten (room_id, runde, discord_id, kat_index, antwort) VALUES (?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE antwort = VALUES(antwort)', [$roomId, $runde, $me, $idx, $text]);
        }
    }
    slf_ok();
}

if ($aktion === 'stopp') {
    if (!$mitglied && !$isHost) slf_fail(403, 'not_member');
    if ($phase !== 'schreiben') slf_fail(409, 'nicht_schreiben');
    slf_q("UPDATE kr_slf_game SET phase = 'stopp', stopp_am = NOW(), ende_am = NOW() + INTERVAL ? SECOND
           WHERE room_id = ? AND phase = 'schreiben'", [SLF_NACHLAUF, $roomId]);
    slf_ok();
}

if ($aktion === 'vote') {
    if (!$mitglied && !$isHost) slf_fail(403, 'not_member');
    if ($phase !== 'abstimmung') slf_fail(409, 'nicht_abstimmung');
    $antwortId = (int)($_POST['antwort_id'] ?? 0);
    $wert = (int)($_POST['wert'] ?? 0);
    $eigene = slf_q('SELECT discord_id FROM kr_slf_antworten WHERE id = ? AND room_id = ? AND runde = ?',
        [$antwortId, $roomId, $runde])->fetchColumn();
    if ($eigene === false) slf_fail(404, 'antwort');
    if ((string)$eigene === $me) slf_fail(403, 'eigene_antwort');
    if ($wert === 0) {
        slf_q('DELETE FROM kr_slf_stimmen WHERE antwort_id = ? AND discord_id = ?', [$antwortId, $me]);
    } elseif ($wert === 1 || $wert === -1) {
        slf_q('INSERT INTO kr_slf_stimmen (antwort_id, discord_id, wert) VALUES (?, ?, ?)
               ON DUPLICATE KEY UPDATE wert = VALUES(wert)', [$antwortId, $me, $wert]);
    } else {
        slf_fail(400, 'input');
    }
    slf_ok();
}

if ($aktion === 'auswerten') {
    if (!$isHost) slf_fail(403, 'host_only');
    if ($phase !== 'abstimmung') slf_fail(409, 'nicht_abstimmung');
    slf_abschliessen($roomId);
    slf_ok();
}

if ($aktion === 'vorschlag') {
    // Jeder Spieler schlägt Kategorien vor, höchstens 5 offene pro Raum
    $text = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 60, 'UTF-8');
    if ($text === '') slf_fail(400, 'leer');
    $offen = (int)slf_q("SELECT COUNT(*) FROM kr_slf_vorschlaege WHERE room_id = ? AND discord_id = ? AND status = 'offen'", [$roomId, $me])->fetchColumn();
    if ($offen >= 5) slf_fail(429, 'zu_viele');
    $name = (string)($user['name'] ?? ($user['username'] ?? ''));
    slf_q('INSERT INTO kr_slf_vorschlaege (room_id, discord_id, username, text) VALUES (?, ?, ?, ?)', [$roomId, $me, $name, $text]);
    slf_ok();
}

if ($aktion === 'vorschlag_annehmen' || $aktion === 'vorschlag_ablehnen') {
    if (!$isHost) slf_fail(403, 'host_only');
    $vid = (int)($_POST['id'] ?? 0);
    $neu = $aktion === 'vorschlag_annehmen' ? 'angenommen' : 'abgelehnt';
    $st = slf_q("UPDATE kr_slf_vorschlaege SET status = ? WHERE id = ? AND room_id = ? AND status = 'offen'", [$neu, $vid, $roomId]);
    if ($st->rowCount() !== 1) slf_fail(404, 'vorschlag');
    slf_ok();
}

if ($aktion === 'kategorien_speichern') {
    // Host hält die Kategorien für die nächste Runde fest, damit alle in der Lobby sie sehen
    if (!$isHost) slf_fail(403, 'host_only');
    if (!in_array($phase, ['lobby', 'auswertung'], true)) slf_fail(409, 'running');
    $kat = slf_kat_parsen((string)($_POST['kategorien'] ?? ''));
    if (count($kat) > SLF_MAX_KAT) slf_fail(400, 'zu_viele_kategorien');
    slf_q('UPDATE kr_slf_game SET kategorien = ? WHERE room_id = ?',
        [$kat ? json_encode($kat, JSON_UNESCAPED_UNICODE) : null, $roomId]);
    slf_ok();
}

if ($aktion === 'abbrechen') {
    // Host bricht die laufende Runde ab: zurück zum Startbildschirm, die Kategorien bleiben stehen
    if (!$isHost) slf_fail(403, 'host_only');
    if ($phase === 'lobby') slf_fail(409, 'lobby');
    slf_q("UPDATE kr_slf_game SET phase = 'lobby', buchstabe = NULL,
           stopp_am = NULL, ende_am = NULL WHERE room_id = ?", [$roomId]);
    slf_ok();
}

if ($aktion !== 'state') slf_fail(400, 'action');

// ---------- Status ----------
$g = slf_game($roomId);
$kategorien = slf_kategorien($g);
$restSek = (int)slf_q("SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), ende_am)) FROM kr_slf_game WHERE room_id = ?", [$roomId])->fetchColumn();

$meine = [];
foreach (slf_q('SELECT kat_index, antwort FROM kr_slf_antworten WHERE room_id = ? AND runde = ? AND discord_id = ?',
    [$roomId, (int)$g['runde'], $me])->fetchAll() as $r) {
    $meine[(string)$r['kat_index']] = $r['antwort'];
}

// Antworten aller Spieler sind erst in der Abstimmung und Auswertung sichtbar
$antworten = [];
if (in_array($g['phase'], ['abstimmung', 'auswertung'], true)) {
    $antworten = slf_q('SELECT a.id, a.kat_index, a.discord_id, a.antwort, a.gueltig, a.punkte,
            r.username,
            COALESCE(SUM(CASE WHEN s.wert = 1 THEN 1 ELSE 0 END), 0) AS up,
            COALESCE(SUM(CASE WHEN s.wert = -1 THEN 1 ELSE 0 END), 0) AS down,
            MAX(CASE WHEN s.discord_id = ? THEN s.wert ELSE 0 END) AS meine_stimme
        FROM kr_slf_antworten a
        LEFT JOIN kr_room_players r ON r.room_id = a.room_id AND r.discord_id = a.discord_id
        LEFT JOIN kr_slf_stimmen s ON s.antwort_id = a.id
        WHERE a.room_id = ? AND a.runde = ?
        GROUP BY a.id, a.kat_index, a.discord_id, a.antwort, a.gueltig, a.punkte, r.username
        ORDER BY a.kat_index, a.id', [$me, $roomId, (int)$g['runde']])->fetchAll();
    $antworten = array_map(fn($a) => [
        'id' => (int)$a['id'],
        'kat' => (int)$a['kat_index'],
        'antwort' => $a['antwort'],
        'name' => $a['username'] ?: 'Spieler',
        'eigene' => (string)$a['discord_id'] === $me,
        'up' => (int)$a['up'],
        'down' => (int)$a['down'],
        'meineStimme' => (int)$a['meine_stimme'],
        'gueltig' => $a['gueltig'] === null ? null : (bool)$a['gueltig'],
        'punkte' => (int)$a['punkte'],
    ], $antworten);
}

$punkte = slf_q('SELECT r.discord_id, r.username, r.avatar, COALESCE(p.punkte, 0) AS punkte
    FROM kr_room_players r
    LEFT JOIN kr_slf_punkte p ON p.room_id = r.room_id AND p.discord_id = r.discord_id
    WHERE r.room_id = ? AND r.last_seen > NOW() - INTERVAL 10 SECOND
    ORDER BY punkte DESC, r.username', [$roomId])->fetchAll();

$vorschlaege = slf_q("SELECT id, username, text FROM kr_slf_vorschlaege WHERE room_id = ? AND status = 'offen' ORDER BY id", [$roomId])->fetchAll();

slf_ok([
    'vorschlaege' => array_map(fn($v) => ['id' => (int)$v['id'], 'name' => $v['username'], 'text' => $v['text']], $vorschlaege),
    'phase' => $g['phase'],
    'runde' => (int)$g['runde'],
    'buchstabe' => $g['buchstabe'],
    'kategorien' => $kategorien,
    'restSek' => $restSek,
    'meine' => (object)$meine,
    'antworten' => $antworten,
    'punkte' => array_map(fn($p) => [
        'name' => $p['username'] ?: 'Spieler',
        'avatar' => kr_avatar((string)$p['discord_id'], $p['avatar']),
        'punkte' => (int)$p['punkte'],
        'eigene' => (string)$p['discord_id'] === $me,
    ], $punkte),
    'isHost' => $isHost,
]);
