<?php
// Version 1.1
// 2 Wahrheiten, 1 Lüge: Schnittstelle für Eingabe, Vorstellen, Abstimmen und Auswertung.
// DEBUG: Fehlertext ausgeben, damit die Ursache sichtbar wird. Danach wieder entfernen.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'server', 'detail' => $e->getMessage()]);
});
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'fatal', 'detail' => $err['message'] . ' in ' . basename($err['file']) . ':' . $err['line']]);
    }
});
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/zwl_lib.php';

header('Content-Type: application/json; charset=utf-8');
zwl_schema();

function zwl_fail(int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function zwl_ok(array $d = []): void {
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE);
    exit;
}

// Bot-Aussagen für den Erzähler-Fall, zufällig gemischt
const ZWL_BOT_AUSSAGEN = [
    'Ich kann rückwärts pfeifen', 'Ich habe schon mal einen Hai gesehen', 'Ich esse Ananas auf Pizza',
    'Ich war schon mal in Island', 'Ich kann zwei Lieder gleichzeitig singen', 'Ich habe einen Bruder',
    'Ich mag Regen lieber als Sonne', 'Ich bin schon mal einen Marathon gelaufen', 'Ich habe noch nie ein Handy verloren',
];

// Bots spielen mit: Aussagen schreiben, als Erzähler öffnen, abstimmen; mit einer Wahrscheinlichkeit pro Aufruf
function zwl_bots_tick(int $roomId, array $aktivIds): void {
    $g = zwl_q('SELECT phase, runde, erzaehler FROM kr_zwl_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g) return;
    $phase = (string)$g['phase'];
    $erzaehler = (string)$g['erzaehler'];
    if ($phase === 'eingabe') {
        $vorhanden = array_map(fn($e) => (string)$e['discord_id'], zwl_q('SELECT discord_id FROM kr_zwl_eingaben WHERE room_id = ?', [$roomId])->fetchAll());
        foreach ($aktivIds as $id) {
            if (!zwl_ist_bot($id) || in_array($id, $vorhanden, true) || random_int(1, 3) !== 1) continue;
            $keys = array_rand(ZWL_BOT_AUSSAGEN, 3);
            zwl_q('INSERT IGNORE INTO kr_zwl_eingaben (room_id, discord_id, a1, a2, a3, luege, gespielt) VALUES (?, ?, ?, ?, ?, ?, 0)',
                [$roomId, $id, ZWL_BOT_AUSSAGEN[$keys[0]], ZWL_BOT_AUSSAGEN[$keys[1]], ZWL_BOT_AUSSAGEN[$keys[2]], random_int(1, 3)]);
        }
    } elseif ($phase === 'vorstellen' && zwl_ist_bot($erzaehler) && random_int(1, 3) === 1) {
        zwl_q("UPDATE kr_zwl_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'vorstellen'", [$roomId]);
    } elseif ($phase === 'abstimmung') {
        $runde = (int)$g['runde'];
        $abstimmende = array_values(array_filter($aktivIds, fn($id) => $id !== $erzaehler));
        $gewaehlt = array_map(fn($s) => (string)$s['waehler'], zwl_q('SELECT waehler FROM kr_zwl_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll());
        foreach ($abstimmende as $id) {
            if (!zwl_ist_bot($id) || in_array($id, $gewaehlt, true) || random_int(1, 3) !== 1) continue;
            zwl_q('INSERT INTO kr_zwl_stimmen (room_id, runde, waehler, wahl) VALUES (?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE wahl = VALUES(wahl)', [$roomId, $runde, $id, random_int(1, 3)]);
        }
        $gewaehlt = array_map(fn($s) => (string)$s['waehler'], zwl_q('SELECT waehler FROM kr_zwl_stimmen WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchAll());
        if ($abstimmende && count(array_intersect($abstimmende, $gewaehlt)) >= count($abstimmende)) zwl_auswerten($roomId);
    }
}

// Wechselt von der Abstimmung zur Auswertung und verteilt die Punkte genau einmal
function zwl_auswerten(int $roomId): void {
    $u = zwl_q("UPDATE kr_zwl_game SET phase = 'auswertung' WHERE room_id = ? AND phase = 'abstimmung'", [$roomId]);
    if ($u->rowCount() !== 1) return; // schon ausgewertet
    $g = zwl_q('SELECT runde, erzaehler FROM kr_zwl_game WHERE room_id = ?', [$roomId])->fetch();
    $e = zwl_q('SELECT luege FROM kr_zwl_eingaben WHERE room_id = ? AND discord_id = ?', [$roomId, $g['erzaehler']])->fetch();
    if (!$e) return;
    $luege = (int)$e['luege'];
    $stimmen = zwl_q('SELECT waehler, wahl FROM kr_zwl_stimmen WHERE room_id = ? AND runde = ?', [$roomId, (int)$g['runde']])->fetchAll();
    $gutSoll = 0;
    foreach ($stimmen as $s) {
        if ((int)$s['wahl'] === $luege) {
            // Richtig geraten: Stimmender bekommt einen Punkt
            zwl_q('INSERT INTO kr_zwl_punkte (room_id, discord_id, punkte) VALUES (?, ?, 1)
                   ON DUPLICATE KEY UPDATE punkte = punkte + 1', [$roomId, $s['waehler']]);
        } else {
            // Reingelegt: Erzähler bekommt einen Punkt
            $gutSoll++;
        }
    }
    if ($gutSoll > 0) {
        zwl_q('INSERT INTO kr_zwl_punkte (room_id, discord_id, punkte) VALUES (?, ?, ?)
               ON DUPLICATE KEY UPDATE punkte = punkte + VALUES(punkte)', [$roomId, $g['erzaehler'], $gutSoll]);
    }
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) zwl_fail(403, 'login');
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = zwl_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) zwl_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = (string)$room['host_id'] === $me;

$mitglied = zwl_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$isHost && !$mitglied) zwl_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');
if ($aktion !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') zwl_fail(405, 'post');

zwl_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
zwl_q('INSERT IGNORE INTO kr_zwl_game (room_id) VALUES (?)', [$roomId]);

$g = zwl_q('SELECT * FROM kr_zwl_game WHERE room_id = ?', [$roomId])->fetch();
$aktive = zwl_spieler($roomId);
$aktivIds = array_map(fn($p) => (string)$p['discord_id'], $aktive);
zwl_bots_tick($roomId, $aktivIds);
$g = zwl_q('SELECT * FROM kr_zwl_game WHERE room_id = ?', [$roomId])->fetch();
$abstimmende = array_values(array_filter($aktivIds, fn($id) => $id !== (string)$g['erzaehler']));

if ($aktion === 'submit') {
    if ($g['phase'] !== 'eingabe') zwl_fail(409, 'nicht_eingabe');
    if (zwl_ist_bot($me)) zwl_fail(403, 'bot');
    $texte = [];
    for ($i = 1; $i <= 3; $i++) {
        $t = mb_substr(trim((string)($_POST['a' . $i] ?? '')), 0, 120, 'UTF-8');
        if ($t === '') zwl_fail(400, 'leer');
        $texte[] = $t;
    }
    $luege = (int)($_POST['luege'] ?? 0);
    if ($luege < 1 || $luege > 3) zwl_fail(400, 'luege');
    zwl_q('INSERT INTO kr_zwl_eingaben (room_id, discord_id, a1, a2, a3, luege, gespielt) VALUES (?, ?, ?, ?, ?, ?, 0)
           ON DUPLICATE KEY UPDATE a1 = VALUES(a1), a2 = VALUES(a2), a3 = VALUES(a3), luege = VALUES(luege)',
        [$roomId, $me, $texte[0], $texte[1], $texte[2], $luege]);
    zwl_ok();
}

if ($aktion === 'start') {
    if (!$isHost) zwl_fail(403, 'host_only');
    if (!in_array($g['phase'], ['eingabe', 'auswertung'], true)) zwl_fail(409, 'running');
    $anzahl = (int)zwl_q('SELECT COUNT(*) FROM kr_zwl_eingaben WHERE room_id = ?', [$roomId])->fetchColumn();
    if ($anzahl < 3) zwl_fail(409, 'zu_wenige');
    $offen = zwl_q('SELECT discord_id FROM kr_zwl_eingaben WHERE room_id = ? AND gespielt = 0', [$roomId])->fetchAll();
    if (!$offen) {
        zwl_q("UPDATE kr_zwl_game SET phase = 'ende' WHERE room_id = ?", [$roomId]);
        zwl_ok(['ende' => true]);
    }
    $wahl = $offen[random_int(0, count($offen) - 1)]['discord_id'];
    zwl_q('UPDATE kr_zwl_eingaben SET gespielt = 1 WHERE room_id = ? AND discord_id = ?', [$roomId, $wahl]);
    zwl_q("UPDATE kr_zwl_game SET phase = 'vorstellen', runde = runde + 1, erzaehler = ? WHERE room_id = ?", [$wahl, $roomId]);
    zwl_ok();
}

if ($aktion === 'abbrechen') {
    if (!$isHost) zwl_fail(403, 'host_only');
    zwl_q("UPDATE kr_zwl_game SET phase = 'eingabe', runde = 0, erzaehler = NULL WHERE room_id = ?", [$roomId]);
    zwl_q('UPDATE kr_zwl_eingaben SET gespielt = 0 WHERE room_id = ?', [$roomId]);
    zwl_q('DELETE FROM kr_zwl_stimmen WHERE room_id = ?', [$roomId]);
    zwl_q('DELETE FROM kr_zwl_punkte WHERE room_id = ?', [$roomId]);
    zwl_ok();
}

if ($aktion === 'oeffnen') {
    if ($g['phase'] !== 'vorstellen') zwl_fail(409, 'nicht_vorstellen');
    if (!$isHost && (string)$g['erzaehler'] !== $me) zwl_fail(403, 'nur_erzaehler_oder_host');
    zwl_q("UPDATE kr_zwl_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'vorstellen'", [$roomId]);
    zwl_ok();
}

if ($aktion === 'vote') {
    if ($g['phase'] !== 'abstimmung') zwl_fail(409, 'nicht_abstimmung');
    if (!in_array($me, $abstimmende, true)) zwl_fail(403, 'kein_abstimmender');
    $wahl = (int)($_POST['wahl'] ?? 0);
    if ($wahl < 1 || $wahl > 3) zwl_fail(400, 'wahl');
    zwl_q('INSERT INTO kr_zwl_stimmen (room_id, runde, waehler, wahl) VALUES (?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE wahl = VALUES(wahl)', [$roomId, (int)$g['runde'], $me, $wahl]);
    // Alle Abstimmenden haben gewählt: automatisch auswerten
    if ($abstimmende) {
        $ph = implode(',', array_fill(0, count($abstimmende), '?'));
        $gewaehlt = (int)zwl_q("SELECT COUNT(*) FROM kr_zwl_stimmen WHERE room_id = ? AND runde = ? AND waehler IN ($ph)",
            array_merge([$roomId, (int)$g['runde']], $abstimmende))->fetchColumn();
        if ($gewaehlt >= count($abstimmende)) zwl_auswerten($roomId);
    }
    zwl_ok();
}

if ($aktion === 'auswerten') {
    if (!$isHost) zwl_fail(403, 'host_only');
    if ($g['phase'] !== 'abstimmung') zwl_fail(409, 'nicht_abstimmung');
    zwl_auswerten($roomId);
    zwl_ok();
}

if ($aktion !== 'state') zwl_fail(400, 'action');

// ---------- Status ----------
$g = zwl_q('SELECT * FROM kr_zwl_game WHERE room_id = ?', [$roomId])->fetch();
$erzaehlerId = $g['erzaehler'] !== null ? (string)$g['erzaehler'] : null;
$ichErzaehler = $erzaehlerId !== null && $erzaehlerId === $me;

$eingaben = zwl_q('SELECT discord_id, a1, a2, a3, luege FROM kr_zwl_eingaben WHERE room_id = ?', [$roomId])->fetchAll();
$eingereicht = count($eingaben);
$uebrig = 0;
$meine = null;
$erzaehlerEingabe = null;
foreach ($eingaben as $e) {
    if ((string)$e['discord_id'] === $me) $meine = ['a1' => $e['a1'], 'a2' => $e['a2'], 'a3' => $e['a3'], 'luege' => (int)$e['luege']];
    if ($erzaehlerId !== null && (string)$e['discord_id'] === $erzaehlerId) $erzaehlerEingabe = $e;
}
$uebrig = (int)zwl_q('SELECT COUNT(*) FROM kr_zwl_eingaben WHERE room_id = ? AND gespielt = 0', [$roomId])->fetchColumn();

// Aussagen: Erzähler sieht sie vor der Abstimmung, alle danach. Die Lüge erst in der Auswertung.
$aussagen = null;
$luegeNr = null;
if ($erzaehlerEingabe && ($g['phase'] === 'abstimmung' || $g['phase'] === 'auswertung' || ($g['phase'] === 'vorstellen' && $ichErzaehler))) {
    $aussagen = [$erzaehlerEingabe['a1'], $erzaehlerEingabe['a2'], $erzaehlerEingabe['a3']];
    if ($g['phase'] === 'auswertung') $luegeNr = (int)$erzaehlerEingabe['luege'];
}

$meineWahl = null;
$abgestimmt = 0;
$ergebnis = [];
if ($g['phase'] === 'abstimmung' || $g['phase'] === 'auswertung') {
    $stimmen = zwl_q('SELECT waehler, wahl FROM kr_zwl_stimmen WHERE room_id = ? AND runde = ?', [$roomId, (int)$g['runde']])->fetchAll();
    $zaehl = [1 => 0, 2 => 0, 3 => 0];
    foreach ($stimmen as $s) {
        $zaehl[(int)$s['wahl']]++;
        if ((string)$s['waehler'] === $me) $meineWahl = (int)$s['wahl'];
        if (in_array((string)$s['waehler'], $abstimmende, true)) $abgestimmt++;
    }
    if ($g['phase'] === 'auswertung' && $aussagen) {
        for ($i = 1; $i <= 3; $i++) {
            $ergebnis[] = ['nr' => $i, 'text' => $aussagen[$i - 1], 'stimmen' => $zaehl[$i], 'luege' => $i === $luegeNr];
        }
    }
}

$punkte = zwl_q('SELECT p.discord_id, p.punkte, r.username FROM kr_zwl_punkte p
    LEFT JOIN kr_room_players r ON r.room_id = p.room_id AND r.discord_id COLLATE utf8mb4_unicode_ci = p.discord_id COLLATE utf8mb4_unicode_ci
    WHERE p.room_id = ? ORDER BY p.punkte DESC, r.username', [$roomId])->fetchAll();

zwl_ok([
    'phase' => $g['phase'],
    'runde' => (int)$g['runde'],
    'erzaehler' => $erzaehlerId !== null ? ['id' => $erzaehlerId, 'name' => $erzaehlerEingabe ? (function () use ($roomId, $erzaehlerId) {
        $n = zwl_q('SELECT username FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $erzaehlerId])->fetchColumn();
        return $n ?: 'Spieler';
    })() : 'Spieler'] : null,
    'ich_erzaehler' => $ichErzaehler,
    'aussagen' => $aussagen,
    'luegeNr' => $luegeNr,
    'ergebnis' => $ergebnis,
    'meine' => $meine,
    'meineWahl' => $meineWahl,
    'eingereicht' => $eingereicht,
    'mindestens' => $eingereicht >= 3,
    'uebrig' => $uebrig,
    'spieler' => array_map(fn($p) => [
        'id' => (string)$p['discord_id'],
        'name' => $p['username'] ?: 'Spieler',
        'eigene' => (string)$p['discord_id'] === $me,
        'bot' => zwl_ist_bot((string)$p['discord_id']),
    ], $aktive),
    'abstimmende' => count($abstimmende),
    'abgestimmt' => $abgestimmt,
    'ich_darf_abstimmen' => in_array($me, $abstimmende, true) && $g['phase'] === 'abstimmung',
    'punkte' => array_map(fn($p) => [
        'id' => (string)$p['discord_id'],
        'name' => $p['username'] ?: 'Spieler',
        'punkte' => (int)$p['punkte'],
        'eigene' => (string)$p['discord_id'] === $me,
    ], $punkte),
    'isHost' => $isHost,
]);
