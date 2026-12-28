<?php
// Version 1.1
// Meinungs-Imposter: JSON-Schnittstelle für Start, Bewerten, Abstimmung und Auswertung.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/mei_lib.php';

header('Content-Type: application/json; charset=utf-8');

function mei_out(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function mei_fehler(string $e): void { mei_out(['ok' => false, 'error' => $e]); }

function mei_zustand(int $rid, string $me, bool $isHost): array {
    $g = mei_q('SELECT * FROM kr_mei_game WHERE room_id = ?', [$rid])->fetch();
    $phase = (string)$g['phase'];
    $runde = (int)$g['runde'];
    $spieler = mei_q("SELECT ro.discord_id, ro.imposter, ro.wert, COALESCE(p.username, ro.discord_id) AS name
        FROM kr_mei_rollen ro
        LEFT JOIN kr_room_players p ON p.room_id = ro.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = ro.discord_id COLLATE utf8mb4_unicode_ci
        WHERE ro.room_id = ? ORDER BY name", [$rid])->fetchAll();
    $ich = null;
    foreach ($spieler as $s) if ((string)$s['discord_id'] === $me) $ich = $s;
    $ichImp = $ich !== null && (int)$ich['imposter'] === 1;

    $frage = null;
    $haltung = null;
    if ((int)$g['frage_idx'] >= 0 && $phase !== 'aus') {
        [$text, $stanz, $wert] = mei_fragen()[(int)$g['frage_idx']];
        $frage = ['text' => $text];
        // Die Crew-Haltung sehen nur die Crew und erst nach der Runde alle
        if (!$ichImp || $phase === 'ende') $haltung = ['stanz' => $stanz, 'wert' => $wert];
        if ($phase === 'ende') $frage['stanz'] = $stanz;
    }

    $stimmen = [];
    foreach (mei_q('SELECT waehler, ziel FROM kr_mei_stimmen WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchAll() as $v) {
        $stimmen[(string)$v['waehler']] = (string)$v['ziel'];
    }

    $liste = [];
    if (in_array($phase, ['abstimmung', 'ende'], true)) {
        $sortiert = $spieler;
        usort($sortiert, fn($a, $b) => (int)$a['wert'] <=> (int)$b['wert']);
        foreach ($sortiert as $s) {
            $liste[] = ['id' => (string)$s['discord_id'], 'name' => (string)$s['name'],
                'wert' => $s['wert'] === null ? null : (int)$s['wert']];
        }
    }

    $aufloesung = [];
    // Bei „weiter“ bleibt der Imposter noch geheim
    if ($phase === 'ende' && $g['gewinner'] !== 'weiter') {
        foreach ($spieler as $s) if ((int)$s['imposter'] === 1) $aufloesung[] = (string)$s['name'];
    }
    $gefangenName = null;
    if ($g['gefangen'] !== null) {
        foreach ($spieler as $s) if ((string)$s['discord_id'] === (string)$g['gefangen']) $gefangenName = (string)$s['name'];
    }

    return [
        'ok' => true,
        'phase' => $phase,
        'runde' => $runde,
        'frage' => $frage,
        'haltung' => $haltung,
        'ich_imposter' => $ichImp,
        'meinWert' => $ich !== null && $ich['wert'] !== null ? (int)$ich['wert'] : null,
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
if (!$user) mei_fehler('login');
$me = (string)$user['id'];

mei_schema();
$code = strtoupper(trim((string)($_GET['code'] ?? '')));
$room = mei_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) mei_fehler('raum');
$rid = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);
mei_q('INSERT IGNORE INTO kr_mei_game (room_id) VALUES (?)', [$rid]);

$action = (string)($_POST['action'] ?? $_GET['action'] ?? '');
if ($action !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') mei_fehler('methode');

mei_bots_tick($rid);
$phase = (string)mei_q('SELECT phase FROM kr_mei_game WHERE room_id = ?', [$rid])->fetchColumn();

switch ($action) {
    case 'start':
        if (!$isHost) mei_fehler('nur_host');
        if (!in_array($phase, ['aus', 'ende'], true)) mei_fehler('running');
        if (!mei_neue_runde($rid)) mei_fehler('zu_wenige');
        mei_out(['ok' => true]);

    case 'bewerten':
        if ($phase !== 'bewerten') mei_fehler('nicht_bewerten');
        $vorhanden = mei_q('SELECT 1 FROM kr_mei_rollen WHERE room_id = ? AND discord_id = ?', [$rid, $me])->fetchColumn();
        if (!$vorhanden) mei_fehler('nicht_dabei');
        $wert = (int)($_POST['wert'] ?? 0);
        if ($wert < 1 || $wert > 10) mei_fehler('wert');
        mei_q('UPDATE kr_mei_rollen SET wert = ? WHERE room_id = ? AND discord_id = ?', [$wert, $rid, $me]);
        $offen = (int)mei_q('SELECT COUNT(*) FROM kr_mei_rollen WHERE room_id = ? AND wert IS NULL', [$rid])->fetchColumn();
        if ($offen === 0) mei_q("UPDATE kr_mei_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'bewerten'", [$rid]);
        mei_out(['ok' => true]);

    case 'abstimmung':
        if (!$isHost) mei_fehler('nur_host');
        if ($phase !== 'bewerten') mei_fehler('nicht_bewerten');
        mei_q("UPDATE kr_mei_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'bewerten'", [$rid]);
        mei_out(['ok' => true]);

    case 'vote':
        if ($phase !== 'abstimmung') mei_fehler('nicht_abstimmung');
        $ziel = (string)($_POST['ziel'] ?? '');
        if ($ziel === $me) mei_fehler('eigene');
        $istSpieler = fn(string $id): bool => (bool)mei_q('SELECT 1 FROM kr_mei_rollen WHERE room_id = ? AND discord_id = ?', [$rid, $id])->fetchColumn();
        if (!$istSpieler($me) || !$istSpieler($ziel)) mei_fehler('nicht_dabei');
        $runde = (int)mei_q('SELECT runde FROM kr_mei_game WHERE room_id = ?', [$rid])->fetchColumn();
        mei_q('INSERT INTO kr_mei_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$rid, $runde, $me, $ziel]);
        $gezaehlt = (int)mei_q('SELECT COUNT(*) FROM kr_mei_stimmen WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchColumn();
        $alle = (int)mei_q('SELECT COUNT(*) FROM kr_mei_rollen WHERE room_id = ?', [$rid])->fetchColumn();
        if ($gezaehlt >= $alle) mei_auszaehlen($rid);
        mei_out(['ok' => true]);

    case 'auszaehlen':
        if (!$isHost) mei_fehler('nur_host');
        if ($phase !== 'abstimmung') mei_fehler('nicht_abstimmung');
        mei_auszaehlen($rid);
        mei_out(['ok' => true]);

    case 'state':
        mei_out(mei_zustand($rid, $me, $isHost));

    default:
        mei_fehler('aktion');
}
