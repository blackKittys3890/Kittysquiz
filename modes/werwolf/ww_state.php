<?php
// Version 1.1
// Werwolf: Spielstand für eine Person. Zeigt nur, was diese Person sehen darf.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/ww_lib.php';
require_once __DIR__ . '/ww_voice.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { http_response_code(401); echo '{}'; exit; }

$code = strtoupper((string)($_GET['code'] ?? ''));
$st = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) { http_response_code(404); echo '{}'; exit; }

$roomId = (int)$room['id'];
$me = (string)$user['id'];
$isHost = kr_room_is_host((int)$room['id'], $me, (string)$room['host_id']);
$g = ww_game($roomId);
$phase = (string)$g['phase'];
$tag = (int)$g['tag'];
$zuschauer = (int)$g['zuschauer'] === 1;
$vorbei = $phase === 'vorbei';

$spieler = ww_spieler($roomId);
$namen = [];
foreach ($spieler as $p) $namen[$p['discord_id']] = $p['username'];
$mine = null;
foreach ($spieler as $p) if ($p['discord_id'] === $me) $mine = $p;
$meLebt = $mine !== null && (int)$mine['lebt'] === 1;
$ichWolf = $mine !== null && $mine['rolle'] === 'werwolf';

// Eigene Nachtaktion und Abstimmung dieser Runde
$meineAktionen = [];
$stimme = null;
$stimmenAnz = 0;
if ($mine !== null) {
    $a = db()->prepare('SELECT aktion, ziel FROM kr_ww_aktionen WHERE room_id = ? AND tag = ? AND discord_id = ?');
    $a->execute([$roomId, $tag, $me]);
    $meineAktionen = $a->fetchAll();
}
$s = db()->prepare('SELECT discord_id, ziel FROM kr_ww_stimmen WHERE room_id = ? AND tag = ?');
$s->execute([$roomId, $tag]);
$stimmenZeilen = $s->fetchAll();
$stimmenAnz = count($stimmenZeilen);
foreach ($stimmenZeilen as $z) if ($z['discord_id'] === $me) $stimme = $z['ziel'];

// Letztes Ergebnis der Seherin (ob die gewählte Person ein Werwolf ist)
$seherinErgebnis = null;
if ($mine !== null && $mine['rolle'] === 'seherin') {
    $l = db()->prepare("SELECT ziel FROM kr_ww_aktionen WHERE room_id = ? AND discord_id = ? AND aktion = 'seherin' AND ziel IS NOT NULL ORDER BY tag DESC LIMIT 1");
    $l->execute([$roomId, $me]);
    $ziel = $l->fetchColumn();
    if ($ziel !== false) {
        $rolle = null;
        foreach ($spieler as $p) if ($p['discord_id'] === $ziel) $rolle = $p['rolle'];
        $seherinErgebnis = ['name' => $namen[$ziel] ?? '?', 'istWerwolf' => $rolle === 'werwolf'];
    }
}

// Die Werwölfe wissen, wer die Werwölfe sind
$wolfKameraden = [];
if ($ichWolf) {
    foreach ($spieler as $p) if ($p['rolle'] === 'werwolf' && $p['discord_id'] !== $me) $wolfKameraden[] = $p['username'];
}

// Live-Opfer der Werwölfe, nur für die Hexe
$opferLive = null;
$opferLiveId = null;
if ($phase === 'nacht' && $mine !== null && $mine['rolle'] === 'hexe') {
    $o = ww_wolf_opfer($roomId, $tag, false);
    $opferLiveId = $o;
    $opferLive = $o !== null ? ($namen[$o] ?? null) : null;
}

[$erledigt, $gesamt] = $phase === 'nacht' ? ww_fortschritt($roomId, $tag) : [0, 0];

// Letzte Tote und Ausgeschiedene für die Anzeige
$tote = $g['letzte_tote'] !== '' ? array_map(fn($id) => $namen[$id] ?? '?', explode(',', $g['letzte_tote'])) : [];
$ausschluss = $g['ausschluss'] !== '' ? ($namen[$g['ausschluss']] ?? null) : null;

// Der Host sieht alle Rollen nur, wenn er nicht mitspielt (Spielleitung), und am Ende des Spiels
$zeigeRollen = ($isHost && $mine === null) || $vorbei;
$liste = [];
foreach ($spieler as $p) {
    $lebt = (int)$p['lebt'] === 1;
    $rolleSichtbar = $zeigeRollen
        || $p['discord_id'] === $me
        || (!$lebt && $zuschauer)
        || ($ichWolf && $p['rolle'] === 'werwolf');
    // Hinweis für die Nacht, ob diese Person heute etwas gemacht hat
    $hatGehandelt = null;
    if ($phase === 'nacht') {
        $hatGehandelt = null;
    } elseif ($phase === 'tag') {
        $hatGehandelt = false;
        foreach ($stimmenZeilen as $z) if ($z['discord_id'] === $p['discord_id']) $hatGehandelt = true;
    }
    $liste[] = [
        'id' => $p['discord_id'],
        'name' => $p['username'],
        'avatar' => kr_avatar($p['discord_id'], $p['avatar']),
        'lebt' => $lebt,
        'rolle' => $rolleSichtbar ? $p['rolle'] : null,
        'rolleName' => $rolleSichtbar ? (WW_ROLLEN_NAMEN[$p['rolle']] ?? $p['rolle']) : null,
        'isMe' => $p['discord_id'] === $me,
        'hatGehandelt' => $hatGehandelt,
    ];
}

echo json_encode([
    'phase' => $phase,
    'tag' => $tag,
    'nachtModus' => $g['nacht_modus'],
    'zuschauer' => $zuschauer,
    'sieger' => $g['sieger'] !== '' ? $g['sieger'] : null,
    'ansagen' => ww_ansagen($g, $spieler),
    'isHost' => $isHost,
    'letzteTote' => $tote,
    'ausschluss' => $ausschluss,
    'fortschritt' => ['erledigt' => $erledigt, 'gesamt' => $gesamt],
    'stimmenAbgegeben' => $stimmenAnz,
    'players' => $liste,
    'me' => $mine === null ? null : [
        'id' => $me,
        'rolle' => $mine['rolle'],
        'rolleName' => WW_ROLLEN_NAMEN[$mine['rolle']] ?? $mine['rolle'],
        'lebt' => $meLebt,
        'hexeHeil' => (int)$mine['hexe_heil'] === 1,
        'hexeGift' => (int)$mine['hexe_gift'] === 1,
        'aktionen' => $meineAktionen,
        'stimme' => $stimme,
        'seherinErgebnis' => $seherinErgebnis,
        'wolfKameraden' => $wolfKameraden,
        'opferLive' => $opferLive,
        'opferLiveId' => $opferLiveId,
    ],
], JSON_UNESCAPED_UNICODE);
// Version 1.1