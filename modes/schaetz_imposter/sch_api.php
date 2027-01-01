<?php
// Version 1.5
// Schätz-Imposter: JSON-Schnittstelle für Start, Schätzen, Abstimmung und Auswertung.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/sch_lib.php';

header('Content-Type: application/json; charset=utf-8');

// Unerwartete Fehler: ins Fehlerprotokoll schreiben und dem Browser eine lesbare JSON-Antwort geben
set_exception_handler(function (Throwable $e): void {
    error_log('[schaetz_api] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode(['ok' => false, 'error' => 'server', 'detail' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
});

function sch_out(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function sch_fehler(string $e): void { sch_out(['ok' => false, 'error' => $e]); }

function sch_zustand(int $rid, string $me, bool $isHost): array {
    $g = sch_q('SELECT * FROM kr_sch_game WHERE room_id = ?', [$rid])->fetch();
    $phase = (string)$g['phase'];
    $runde = (int)$g['runde'];
    $spieler = sch_q("SELECT ro.discord_id, ro.imposter, ro.zahl, COALESCE(p.username, ro.discord_id) AS name
        FROM kr_sch_rollen ro
        LEFT JOIN kr_room_players p ON p.room_id = ro.room_id AND ro.discord_id COLLATE utf8mb4_unicode_ci = p.discord_id
        WHERE ro.room_id = ? ORDER BY name", [$rid])->fetchAll();
    $ich = null;
    foreach ($spieler as $s) if ((string)$s['discord_id'] === $me) $ich = $s;

    $frage = null;
    $loesung = null;
    $bereich = null;
    $frage2 = null;
    $ichImp = $ich !== null && (int)$ich['imposter'] === 1;
    if ((int)$g['frage_idx'] >= 0 && $phase !== 'aus') {
        [$text, $zahl, $einheit] = sch_fragen()[(int)$g['frage_idx']];
        $frage = ['text' => $text, 'einheit' => $einheit];
        // Die Crew kennt nur einen Bereich, die exakte Lösung gibt es erst nach der Runde
        if ($phase === 'ende') {
            $loesung = $zahl;
        } elseif (!$ichImp) {
            $bereich = sch_bereich($rid, $runde, (int)$g['frage_idx'], (float)$zahl);
        }
        // Variante 2: der Imposter sieht seine eigene Frage, nach der Runde beide Lösungen
        if ((int)$g['variante'] === 2 && (int)$g['frage2_idx'] >= 0) {
            [$t2, $z2, $e2] = sch_fragen()[(int)$g['frage2_idx']];
            if ($phase === 'ende') {
                $frage2 = ['text' => $t2, 'einheit' => $e2, 'loesung' => $z2];
            } elseif ($ichImp) {
                $frage = ['text' => $t2, 'einheit' => $e2, 'andere' => true];
            }
        }
    }

    $stimmen = [];
    foreach (sch_q('SELECT waehler, ziel FROM kr_sch_stimmen WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchAll() as $v) {
        $stimmen[(string)$v['waehler']] = (string)$v['ziel'];
    }

    $liste = [];
    if (in_array($phase, ['abstimmung', 'ende'], true)) {
        $sortiert = $spieler;
        usort($sortiert, fn($a, $b) => (float)$a['zahl'] <=> (float)$b['zahl']);
        foreach ($sortiert as $s) {
            $liste[] = ['id' => (string)$s['discord_id'], 'name' => (string)$s['name'],
                'zahl' => $s['zahl'] === null ? null : (float)$s['zahl']];
        }
    }

    $aufloesung = [];
    if ($phase === 'ende') {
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
        'frage2' => $frage2,
        'variante' => (int)$g['variante'],
        'loesung' => $loesung,
        'bereich' => $bereich,
        'ich_imposter' => $ich !== null && (int)$ich['imposter'] === 1,
        'meineZahl' => $ich !== null && $ich['zahl'] !== null ? (float)$ich['zahl'] : null,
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
        'now_ms' => (int)round(microtime(true) * 1000),
    ];
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) sch_fehler('login');
$me = (string)$user['id'];

sch_schema();
$code = strtoupper(trim((string)($_GET['code'] ?? '')));
$room = sch_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) sch_fehler('raum');
$rid = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);
sch_q('INSERT IGNORE INTO kr_sch_game (room_id) VALUES (?)', [$rid]);

$action = (string)($_POST['action'] ?? $_GET['action'] ?? '');
if ($action !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') sch_fehler('methode');

sch_bots_tick($rid);
$phase = (string)sch_q('SELECT phase FROM kr_sch_game WHERE room_id = ?', [$rid])->fetchColumn();

switch ($action) {
    case 'start':
        if (!$isHost) sch_fehler('nur_host');
        if (!in_array($phase, ['aus', 'ende'], true)) sch_fehler('running');
        if (!sch_neue_runde($rid)) sch_fehler('zu_wenige');
        sch_out(['ok' => true]);

    case 'schaetzen':
        if ($phase !== 'schaetzen') sch_fehler('nicht_schaetzen');
        $vorhanden = sch_q('SELECT 1 FROM kr_sch_rollen WHERE room_id = ? AND discord_id = ?', [$rid, $me])->fetchColumn();
        if (!$vorhanden) sch_fehler('nicht_dabei');
        $roh = str_replace(',', '.', trim((string)($_POST['zahl'] ?? '')));
        if (!is_numeric($roh) || abs((float)$roh) > 1e12) sch_fehler('zahl');
        sch_q('UPDATE kr_sch_rollen SET zahl = ? WHERE room_id = ? AND discord_id = ?', [(float)$roh, $rid, $me]);
        $offen = (int)sch_q('SELECT COUNT(*) FROM kr_sch_rollen WHERE room_id = ? AND zahl IS NULL', [$rid])->fetchColumn();
        if ($offen === 0) sch_q("UPDATE kr_sch_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'schaetzen'", [$rid]);
        sch_out(['ok' => true]);

    case 'abstimmung':
        if (!$isHost) sch_fehler('nur_host');
        if ($phase !== 'schaetzen') sch_fehler('nicht_schaetzen');
        sch_q("UPDATE kr_sch_game SET phase = 'abstimmung' WHERE room_id = ? AND phase = 'schaetzen'", [$rid]);
        sch_out(['ok' => true]);

    case 'vote':
        if ($phase !== 'abstimmung') sch_fehler('nicht_abstimmung');
        $ziel = (string)($_POST['ziel'] ?? '');
        if ($ziel === $me) sch_fehler('eigene');
        $istSpieler = fn(string $id): bool => (bool)sch_q('SELECT 1 FROM kr_sch_rollen WHERE room_id = ? AND discord_id = ?', [$rid, $id])->fetchColumn();
        if (!$istSpieler($me) || !$istSpieler($ziel)) sch_fehler('nicht_dabei');
        $runde = (int)sch_q('SELECT runde FROM kr_sch_game WHERE room_id = ?', [$rid])->fetchColumn();
        sch_q('INSERT INTO kr_sch_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$rid, $runde, $me, $ziel]);
        $gezaehlt = (int)sch_q('SELECT COUNT(*) FROM kr_sch_stimmen WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchColumn();
        $alle = (int)sch_q('SELECT COUNT(*) FROM kr_sch_rollen WHERE room_id = ?', [$rid])->fetchColumn();
        if ($gezaehlt >= $alle) sch_auszaehlen($rid);
        sch_out(['ok' => true]);

    case 'auszaehlen':
        if (!$isHost) sch_fehler('nur_host');
        if ($phase !== 'abstimmung') sch_fehler('nicht_abstimmung');
        sch_auszaehlen($rid);
        sch_out(['ok' => true]);

    case 'variante':
        if (!$isHost) sch_fehler('nur_host');
        if (!in_array($phase, ['aus', 'ende'], true)) sch_fehler('running');
        $v = (int)($_POST['variante'] ?? 1) === 2 ? 2 : 1;
        sch_q('UPDATE kr_sch_game SET variante = ? WHERE room_id = ?', [$v, $rid]);
        sch_out(['ok' => true]);

    case 'state':
        sch_out(sch_zustand($rid, $me, $isHost));

    default:
        sch_fehler('aktion');
}
