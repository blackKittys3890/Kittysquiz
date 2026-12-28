<?php
// Version 1.1
// Speed-Kopie: JSON-Schnittstelle für Start, Abgabe der Kopie, Abstimmung und Zustand.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/sk_lib.php';

header('Content-Type: application/json; charset=utf-8');

function sk_out(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function sk_fehler(string $e): void { sk_out(['ok' => false, 'error' => $e]); }

function sk_zustand(int $rid, string $me, bool $isHost): array {
    $g = sk_q('SELECT * FROM kr_sk_game WHERE room_id = ?', [$rid])->fetch();
    $phase = (string)$g['phase'];
    $runde = (int)$g['runde'];

    $namen = [];
    foreach (sk_q("SELECT t.discord_id, COALESCE(p.username, t.discord_id) AS name FROM kr_sk_teilnehmer t
        LEFT JOIN kr_room_players p ON p.room_id = t.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = t.discord_id COLLATE utf8mb4_unicode_ci
        WHERE t.room_id = ? AND t.runde = ?", [$rid, $runde])->fetchAll() as $r) {
        $namen[(string)$r['discord_id']] = (string)$r['name'];
    }
    $dabei = isset($namen[$me]);

    $kopien = [];
    foreach (sk_q('SELECT discord_id, bild FROM kr_sk_kopien WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchAll() as $k) {
        $kopien[(string)$k['discord_id']] = (string)$k['bild'];
    }

    $stimmen = [];
    foreach (sk_q('SELECT waehler, ziel FROM kr_sk_stimmen WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchAll() as $v) {
        $stimmen[(string)$v['waehler']] = (string)$v['ziel'];
    }

    $out = [
        'ok' => true,
        'phase' => $phase,
        'runde' => $runde,
        'motiv' => $phase === 'aus' ? null : (int)$g['motiv'],
        'ende_ms' => (int)$g['ende_ms'],
        'now_ms' => sk_zeit_ms(),
        'isHost' => $isHost,
        'ich_dabei' => $dabei,
        'teilnehmer' => count($namen),
        'abgegeben' => isset($kopien[$me]),
        'abgegebenZahl' => count($kopien),
        'meineStimme' => isset($stimmen[$me]) ? sk_token($rid, $runde, $stimmen[$me]) : null,
        'abgestimmt' => count($stimmen),
    ];

    // Anonyme Galerie in der Abstimmung, mit Namen und Stimmen erst am Ende
    if ($phase === 'vote' || $phase === 'ende') {
        $zaehl = [];
        foreach ($stimmen as $ziel) $zaehl[$ziel] = ($zaehl[$ziel] ?? 0) + 1;
        $galerie = [];
        foreach ($kopien as $id => $bild) {
            $eintrag = ['token' => sk_token($rid, $runde, $id), 'bild' => $bild];
            if ($phase === 'ende') {
                $eintrag['name'] = $namen[$id] ?? '–';
                $eintrag['stimmen'] = $zaehl[$id] ?? 0;
            }
            $galerie[] = $eintrag;
        }
        // Reihenfolge zufällig, aber je Runde stabil
        usort($galerie, fn($a, $b) => strcmp(sha1($a['token'] . $runde), sha1($b['token'] . $runde)));
        $out['galerie'] = $galerie;
        $out['meinEigenerToken'] = isset($kopien[$me]) ? sk_token($rid, $runde, $me) : null;
    }
    if ($phase === 'ende') {
        $max = 0;
        foreach ($kopien as $id => $_) $max = max($max, $zaehl[$id] ?? 0);
        $sieger = [];
        foreach ($kopien as $id => $_) {
            if (($zaehl[$id] ?? 0) === $max && $max > 0) $sieger[] = $namen[$id] ?? '–';
        }
        $out['sieger'] = $sieger;
    }
    return $out;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) sk_fehler('login');
$me = (string)$user['id'];

sk_schema();
$code = strtoupper(trim((string)($_GET['code'] ?? '')));
$room = sk_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) sk_fehler('raum');
$rid = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);
sk_q('INSERT IGNORE INTO kr_sk_game (room_id) VALUES (?)', [$rid]);

$action = (string)($_POST['action'] ?? $_GET['action'] ?? '');
if ($action !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') sk_fehler('methode');
sk_bots_tick($rid);

switch ($action) {
    case 'start':
        if (!$isHost) sk_fehler('nur_host');
        $phase = (string)sk_q('SELECT phase FROM kr_sk_game WHERE room_id = ?', [$rid])->fetchColumn();
        if (!in_array($phase, ['aus', 'ende'], true)) sk_fehler('running');
        if (!sk_neue_runde($rid)) sk_fehler('zu_wenige');
        sk_out(['ok' => true]);

    case 'abgeben':
        sk_pruefe($rid);
        $g = sk_q('SELECT phase, runde FROM kr_sk_game WHERE room_id = ?', [$rid])->fetch();
        if ($g['phase'] !== 'malen') sk_fehler('zeit');
        $runde = (int)$g['runde'];
        $dabei = sk_q('SELECT 1 FROM kr_sk_teilnehmer WHERE room_id = ? AND runde = ? AND discord_id = ?', [$rid, $runde, $me])->fetchColumn();
        if (!$dabei) sk_fehler('nicht_dabei');
        $bild = (string)($_POST['bild'] ?? '');
        if (!str_starts_with($bild, 'data:image/png;base64,') || strlen($bild) > SK_MAX_BILD) sk_fehler('bild');
        $neu = sk_q('INSERT IGNORE INTO kr_sk_kopien (room_id, runde, discord_id, bild) VALUES (?, ?, ?, ?)',
            [$rid, $runde, $me, $bild])->rowCount();
        if ($neu === 0) sk_fehler('schon_abgegeben');
        sk_pruefe($rid);
        sk_out(['ok' => true]);

    case 'vote':
        sk_pruefe($rid);
        $g = sk_q('SELECT phase, runde FROM kr_sk_game WHERE room_id = ?', [$rid])->fetch();
        if ($g['phase'] !== 'vote') sk_fehler('nicht_abstimmung');
        $runde = (int)$g['runde'];
        $token = (string)($_POST['token'] ?? '');
        $ziel = null;
        foreach (sk_q('SELECT discord_id FROM kr_sk_kopien WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchAll() as $k) {
            if (sk_token($rid, $runde, (string)$k['discord_id']) === $token) $ziel = (string)$k['discord_id'];
        }
        if ($ziel === null) sk_fehler('kopie');
        if ($ziel === $me) sk_fehler('eigene');
        $dabei = sk_q('SELECT 1 FROM kr_sk_teilnehmer WHERE room_id = ? AND runde = ? AND discord_id = ?', [$rid, $runde, $me])->fetchColumn();
        if (!$dabei) sk_fehler('nicht_dabei');
        sk_q('INSERT INTO kr_sk_stimmen (room_id, runde, waehler, ziel) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE ziel = VALUES(ziel)', [$rid, $runde, $me, $ziel]);
        $gezaehlt = (int)sk_q('SELECT COUNT(*) FROM kr_sk_stimmen WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchColumn();
        $teilnehmer = (int)sk_q('SELECT COUNT(*) FROM kr_sk_teilnehmer WHERE room_id = ? AND runde = ?', [$rid, $runde])->fetchColumn();
        if ($gezaehlt >= $teilnehmer) sk_auszaehlen($rid);
        sk_out(['ok' => true]);

    case 'auszaehlen':
        if (!$isHost) sk_fehler('nur_host');
        $phase = (string)sk_q('SELECT phase FROM kr_sk_game WHERE room_id = ?', [$rid])->fetchColumn();
        if ($phase !== 'vote') sk_fehler('nicht_abstimmung');
        sk_auszaehlen($rid);
        sk_out(['ok' => true]);

    case 'state':
        sk_pruefe($rid);
        sk_out(sk_zustand($rid, $me, $isHost));

    default:
        sk_fehler('aktion');
}
