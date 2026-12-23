<?php
// Version 1.1
// Emoji-Erklärer mit Saboteur: JSON-Schnittstelle für Start, Emojis, Tipps, Abstimmung und Auswertung.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/emo_lib.php';

header('Content-Type: application/json; charset=utf-8');

function emo_out(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function emo_fehler(string $e): void { emo_out(['ok' => false, 'error' => $e]); }

function emo_zustand(int $rid, string $me, bool $isHost): array {
    $g = emo_q('SELECT * FROM kr_emo_game WHERE room_id = ?', [$rid])->fetch();
    $phase = (string)$g['phase'];
    $runde = (int)$g['runde'];
    $spieler = emo_q("SELECT ro.discord_id, ro.saboteur, COALESCE(p.username, ro.discord_id) AS name
        FROM kr_emo_rollen ro
        LEFT JOIN kr_room_players p ON p.room_id = ro.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = ro.discord_id COLLATE utf8mb4_unicode_ci
        WHERE ro.room_id = ? ORDER BY name", [$rid])->fetchAll();
    $ich = null;
    foreach ($spieler as $s) if ((string)$s['discord_id'] === $me) $ich = $s;
    $ichSab = $ich !== null && (int)$ich['saboteur'] === 1;
    $ichErk = (string)$g['erklaerer'] === $me && $phase !== 'aus';

    // Den Begriff kennen alle außer den Saboteuren; nach der Runde sehen ihn alle
    $begriff = null;
    if ($g['begriff_idx'] !== null && (int)$g['begriff_idx'] >= 0 && $phase !== 'aus') {
        if (!$ichSab || $phase === 'ende') $begriff = emo_begriffe()[(int)$g['begriff_idx']];
    }

    $erkName = null;
    foreach ($spieler as $s) if ((string)$s['discord_id'] === (string)$g['erklaerer']) $erkName = (string)$s['name'];

    $tipps = [];
    foreach (emo_q('SELECT discord_id, text, richtig FROM kr_emo_raten WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchAll() as $t) {
        $tipps[(string)$t['discord_id']] = ['text' => (string)$t['text'], 'richtig' => (int)$t['richtig'] === 1];
    }

    $stimmen = [];
    foreach (emo_q('SELECT waehler, ziel FROM kr_emo_stimmen WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchAll() as $v) {
        $stimmen[(string)$v['waehler']] = (string)$v['ziel'];
    }

    // Tipps aller Rater, sichtbar in Abstimmung und Auflösung
    $liste = [];
    if (in_array($phase, ['abstimmung', 'ende'], true)) {
        foreach ($spieler as $s) {
            $id = (string)$s['discord_id'];
            if (!isset($tipps[$id])) continue;
            $liste[] = ['id' => $id, 'name' => (string)$s['name'], 'text' => $tipps[$id]['text'], 'richtig' => $tipps[$id]['richtig']];
        }
    }

    $aufloesung = [];
    if ($phase === 'ende') {
        foreach ($spieler as $s) if ((int)$s['saboteur'] === 1) $aufloesung[] = (string)$s['name'];
    }
    $gefangenName = null;
    if ($g['gefangen'] !== null) {
        foreach ($spieler as $s) if ((string)$s['discord_id'] === (string)$g['gefangen']) $gefangenName = (string)$s['name'];
    }

    $raterAnz = count($spieler) - 1;
    return [
        'ok' => true,
        'phase' => $phase,
        'runde' => $runde,
        'begriff' => $begriff,
        'emojis' => $g['emojis'] ?: null,
        'erklaererName' => $erkName,
        'ich_erklaerer' => $ichErk,
        'ich_saboteur' => $ichSab,
        'meinTipp' => $tipps[$me]['text'] ?? null,
        'getippt' => count($tipps),
        'zuTippen' => max(0, $raterAnz),
        'spieler' => array_map(fn($s) => ['id' => (string)$s['discord_id'], 'name' => (string)$s['name'],
            'eigene' => (string)$s['discord_id'] === $me], $spieler),
        'liste' => $liste,
        'meineStimme' => $stimmen[$me] ?? null,
        'abgestimmt' => count($stimmen),
        'abstimmende' => count($spieler),
        'aufloesung' => $aufloesung,
        'gefangen' => $gefangenName,
        'gewinner' => $g['gewinner'],
        'isHost' => $isHost,
    ];
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) emo_fehler('login');
$me = (string)$user['id'];

emo_schema();
$code = strtoupper(trim((string)($_GET['code'] ?? '')));
$room = emo_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) emo_fehler('raum');
$rid = (int)$room['id'];
$isHost = (string)$room['host_id'] === $me;
emo_q('INSERT IGNORE INTO kr_emo_game (room_id) VALUES (?)', [$rid]);

$action = (string)($_POST['action'] ?? $_GET['action'] ?? '');
if ($action !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') emo_fehler('methode');

emo_bots_tick($rid);
$g = emo_q('SELECT phase, runde, erklaerer FROM kr_emo_game WHERE room_id = ?', [$rid])->fetch();
$phase = (string)$g['phase'];
$runde = (int)$g['runde'];

switch ($action) {
    case 'start':
        if (!$isHost) emo_fehler('nur_host');
        if (!in_array($phase, ['aus', 'ende'], true)) emo_fehler('running');
        if (!emo_neue_runde($rid)) emo_fehler('zu_wenige');
        emo_out(['ok' => true]);

    case 'emojis':
        if ($phase !== 'erklaeren') emo_fehler('nicht_erklaeren');
        if ((string)$g['erklaerer'] !== $me) emo_fehler('nicht_erklaerer');
        $ok = emo_emojis_pruefen((string)($_POST['emojis'] ?? ''));
        if ($ok === null) emo_fehler('emojis');
        emo_q("UPDATE kr_emo_game SET emojis = ?, phase = 'raten' WHERE room_id = ? AND phase = 'erklaeren'", [$ok, $rid]);
        emo_out(['ok' => true]);

    case 'tipp':
        if ($phase !== 'raten') emo_fehler('nicht_raten');
        if ((string)$g['erklaerer'] === $me) emo_fehler('erklaerer');
        $vorhanden = emo_q('SELECT 1 FROM kr_emo_rollen WHERE room_id = ? AND discord_id = ?', [$rid, $me])->fetchColumn();
        if (!$vorhanden) emo_fehler('nicht_dabei');
        $text = trim((string)($_POST['text'] ?? ''));
        if ($text === '' || mb_strlen($text, 'UTF-8') > 60) emo_fehler('tipp');
        $begriffIdx = (int)emo_q('SELECT begriff_idx FROM kr_emo_game WHERE room_id = ?', [$rid])->fetchColumn();
        $richtig = emo_richtig($text, emo_begriffe()[$begriffIdx]) ? 1 : 0;
        emo_q('INSERT INTO kr_emo_raten (room_id, runde, discord_id, text, richtig) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE text = VALUES(text), richtig = VALUES(richtig)', [$rid, $runde, $me, $text, $richtig]);
        $getippt = (int)emo_q('SELECT COUNT(*) FROM kr_emo_raten WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchColumn();
        $zuTippen = (int)emo_q('SELECT COUNT(*) FROM kr_emo_rollen WHERE room_id = ?', [$rid])->fetchColumn() - 1;
        if ($getippt >= $zuTippen) emo_q("UPDATE kr_emo_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'raten'", [$rid]);
        emo_out(['ok' => true]);

    case 'abstimmung':
        if (!$isHost) emo_fehler('nur_host');
        if ($phase !== 'raten') emo_fehler('nicht_raten');
        emo_q("UPDATE kr_emo_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'raten'", [$rid]);
        emo_out(['ok' => true]);

    case 'vote':
        if ($phase !== 'abstimmung') emo_fehler('nicht_abstimmung');
        $ziel = (string)($_POST['ziel'] ?? '');
        if ($ziel === $me) emo_fehler('eigene');
        $istSpieler = fn(string $id): bool => (bool)emo_q('SELECT 1 FROM kr_emo_rollen WHERE room_id = ? AND discord_id = ?', [$rid, $id])->fetchColumn();
        if (!$istSpieler($me) || !$istSpieler($ziel)) emo_fehler('nicht_dabei');
        emo_q('INSERT INTO kr_emo_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$rid, $runde, $me, $ziel]);
        $gezaehlt = (int)emo_q('SELECT COUNT(*) FROM kr_emo_stimmen WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchColumn();
        $alle = (int)emo_q('SELECT COUNT(*) FROM kr_emo_rollen WHERE room_id = ?', [$rid])->fetchColumn();
        if ($gezaehlt >= $alle) emo_auszaehlen($rid);
        emo_out(['ok' => true]);

    case 'auszaehlen':
        if (!$isHost) emo_fehler('nur_host');
        if ($phase !== 'abstimmung') emo_fehler('nicht_abstimmung');
        emo_auszaehlen($rid);
        emo_out(['ok' => true]);

    case 'reset':
        // Bricht das laufende Spiel ab und setzt Runde, Rollen, Raten und Stimmen zurück
        if (!$isHost) emo_fehler('nur_host');
        emo_q("UPDATE kr_emo_game SET phase = 'aus', begriff_idx = -1, erklaerer = NULL, emojis = NULL, gefangen = NULL, gewinner = NULL WHERE room_id = ?", [$rid]);
        emo_q('DELETE FROM kr_emo_rollen WHERE room_id = ?', [$rid]);
        emo_q('DELETE FROM kr_emo_raten WHERE room_id = ?', [$rid]);
        emo_q('DELETE FROM kr_emo_stimmen WHERE room_id = ?', [$rid]);
        emo_out(['ok' => true]);

    case 'state':
        emo_out(emo_zustand($rid, $me, $isHost));

    default:
        emo_fehler('aktion');
}
