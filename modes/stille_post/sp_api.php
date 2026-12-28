<?php
// Version 1.2
// Stille Post Extrem: JSON-Schnittstelle für Start, Abgabe und Zustand.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/sp_lib.php';

header('Content-Type: application/json; charset=utf-8');

function sp_out(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function sp_fehler(string $e): void { sp_out(['ok' => false, 'error' => $e]); }

function sp_zustand(int $rid, string $me, bool $isHost): array {
    $g = sp_q('SELECT * FROM kr_sp_game WHERE room_id = ?', [$rid])->fetch();
    $phase = (string)$g['phase'];
    $runde = (int)$g['runde'];
    $n = (int)$g['n'];
    $s = (int)$g['schritt'];
    $modus = sp_modus_von($rid);

    $namen = [];
    foreach (sp_q("SELECT ro.discord_id, COALESCE(p.username, ro.discord_id) AS name FROM kr_sp_spieler ro
        LEFT JOIN kr_room_players p ON p.room_id = ro.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = ro.discord_id COLLATE utf8mb4_unicode_ci
        WHERE ro.room_id = ? AND ro.runde = ?", [$rid, $runde])->fetchAll() as $r) {
        $namen[(string)$r['discord_id']] = (string)$r['name'];
    }

    $pos = null;
    if ($phase === 'laufen' || $phase === 'ende') {
        $pos = sp_q('SELECT pos FROM kr_sp_spieler WHERE room_id = ? AND runde = ? AND discord_id = ?',
            [$rid, $runde, $me])->fetchColumn();
        $pos = $pos === false ? null : (int)$pos;
    }

    $out = [
        'ok' => true,
        'phase' => $phase,
        'runde' => $runde,
        'schritt' => $s,
        'schritte' => $n,
        'typ' => $phase === 'laufen' ? sp_typ($s, $modus) : null,
        'modus' => $modus,
        'frame' => $phase === 'laufen' ? sp_frame($s, $modus) : null,
        'ende_ms' => (int)$g['ende_ms'],
        'now_ms' => sp_zeit_ms(),
        'isHost' => $isHost,
        'mitspieler' => count($namen),
        'ich_dabei' => $pos !== null,
    ];

    if ($phase === 'laufen' && $pos !== null) {
        $kette = (($pos - $s) % $n + $n) % $n;
        $out['kette'] = $kette;
        $eigener = sp_q('SELECT inhalt FROM kr_sp_eintraege WHERE room_id = ? AND runde = ? AND kette = ? AND schritt = ?',
            [$rid, $runde, $kette, $s])->fetchColumn();
        $out['abgegeben'] = $eigener !== false;
        $vorher = null;
        if ($s > 0) {
            $vorher = sp_q('SELECT inhalt FROM kr_sp_eintraege WHERE room_id = ? AND runde = ? AND kette = ? AND schritt = ?',
                [$rid, $runde, $kette, $s - 1])->fetchColumn();
        }
        $out['vorher'] = $vorher === false ? null : (string)$vorher;
        $out['abgegebenZahl'] = (int)sp_q('SELECT COUNT(*) FROM kr_sp_eintraege WHERE room_id = ? AND runde = ? AND schritt = ?',
            [$rid, $runde, $s])->fetchColumn();
    }

    if ($phase === 'ende') {
        $ketten = [];
        for ($c = 0; $c < $n; $c++) {
            $schritte = [];
            for ($k = 0; $k < $n; $k++) {
                $e = sp_q('SELECT autor, inhalt FROM kr_sp_eintraege WHERE room_id = ? AND runde = ? AND kette = ? AND schritt = ?',
                    [$rid, $runde, $c, $k])->fetch();
                $schritte[] = [
                    'typ' => sp_typ($k, $modus),
                    'inhalt' => $e ? (string)$e['inhalt'] : '',
                    'autor' => $e ? ($namen[(string)$e['autor']] ?? '–') : '–',
                ];
            }
            $ketten[] = $schritte;
        }
        $out['ketten'] = $ketten;
    }
    return $out;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) sp_fehler('login');
$me = (string)$user['id'];

sp_schema();
$code = strtoupper(trim((string)($_GET['code'] ?? '')));
$room = sp_q('SELECT id, host_id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) sp_fehler('raum');
$rid = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);
sp_q('INSERT IGNORE INTO kr_sp_game (room_id) VALUES (?)', [$rid]);

$action = (string)($_POST['action'] ?? $_GET['action'] ?? '');
if ($action !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') sp_fehler('methode');
sp_bots_tick($rid);

switch ($action) {
    case 'modus':
        if (!$isHost) sp_fehler('nur_host');
        $phase = (string)sp_q('SELECT phase FROM kr_sp_game WHERE room_id = ?', [$rid])->fetchColumn();
        if (!in_array($phase, ['aus', 'ende'], true)) sp_fehler('running');
        $m = (string)($_POST['modus'] ?? '');
        if (!in_array($m, SP_MODI, true)) sp_fehler('modus');
        sp_q('INSERT INTO kr_sp_einstellung (room_id, modus) VALUES (?, ?) ON DUPLICATE KEY UPDATE modus = VALUES(modus)', [$rid, $m]);
        sp_out(['ok' => true]);

    case 'start':
        if (!$isHost) sp_fehler('nur_host');
        $phase = (string)sp_q('SELECT phase FROM kr_sp_game WHERE room_id = ?', [$rid])->fetchColumn();
        if (!in_array($phase, ['aus', 'ende'], true)) sp_fehler('running');
        if (!sp_neue_runde($rid)) sp_fehler('zu_wenige');
        sp_out(['ok' => true]);

    case 'abgeben':
        sp_pruefe($rid);
        $g = sp_q('SELECT phase, runde, schritt, n FROM kr_sp_game WHERE room_id = ?', [$rid])->fetch();
        if ($g['phase'] !== 'laufen') sp_fehler('nicht_laufend');
        $runde = (int)$g['runde'];
        $s = (int)$g['schritt'];
        $n = (int)$g['n'];
        $pos = sp_q('SELECT pos FROM kr_sp_spieler WHERE room_id = ? AND runde = ? AND discord_id = ?',
            [$rid, $runde, $me])->fetchColumn();
        if ($pos === false) sp_fehler('nicht_dabei');
        $kette = (((int)$pos - $s) % $n + $n) % $n;
        $modus = sp_modus_von($rid);
        $typ = sp_typ($s, $modus);
        $inhalt = (string)($_POST['inhalt'] ?? '');
        if ($typ === 'bild') {
            if (!str_starts_with($inhalt, 'data:image/png;base64,') || strlen($inhalt) > SP_MAX_BILD) sp_fehler('bild');
        } else {
            $inhalt = trim($inhalt);
            if ($inhalt === '' || mb_strlen($inhalt, 'UTF-8') > 60) sp_fehler('text');
        }
        $neu = sp_q('INSERT IGNORE INTO kr_sp_eintraege (room_id, runde, kette, schritt, autor, inhalt) VALUES (?, ?, ?, ?, ?, ?)',
            [$rid, $runde, $kette, $s, $me, $inhalt])->rowCount();
        if ($neu === 0) sp_fehler('schon_abgegeben');
        sp_pruefe($rid);
        sp_out(['ok' => true]);

    case 'state':
        sp_pruefe($rid);
        sp_out(sp_zustand($rid, $me, $isHost));

    default:
        sp_fehler('aktion');
}
