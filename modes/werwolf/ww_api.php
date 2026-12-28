<?php
// Version 1.0
// Werwolf: Aktionen (Start, Nachtaktionen, Abstimmung, Host-Schritte). Antwortet immer mit JSON.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/ww_lib.php';

header('Content-Type: application/json; charset=utf-8');

function ww_antwort(array $daten, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) ww_antwort(['ok' => false, 'fehler' => 'Nicht angemeldet.'], 401);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') ww_antwort(['ok' => false, 'fehler' => 'Nur POST.'], 405);

$code = strtoupper((string)($_POST['code'] ?? ''));
$st = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) ww_antwort(['ok' => false, 'fehler' => 'Raum nicht gefunden.'], 404);

$roomId = (int)$room['id'];
$me = (string)$user['id'];
$isHost = kr_room_is_host((int)$room['id'], $me, (string)$room['host_id']);
$g = ww_game($roomId);
$phase = (string)$g['phase'];
$tag = (int)$g['tag'];
$action = (string)($_POST['action'] ?? '');

$spieler = ww_spieler($roomId);
$byId = [];
foreach ($spieler as $p) $byId[$p['discord_id']] = $p;

if ($action === 'start') {
    if (!$isHost) ww_antwort(['ok' => false, 'fehler' => 'Nur der Host startet das Spiel.'], 403);
    if (!in_array($phase, ['idle', 'vorbei'], true)) ww_antwort(['ok' => false, 'fehler' => 'Das Spiel läuft schon.'], 409);
    $fehler = ww_start(
        $roomId,
        !empty($_POST['seherin']),
        !empty($_POST['hexe']),
        !empty($_POST['matratze']),
        ($_POST['nacht'] ?? '') === 'host' ? 'host' : 'app',
        !empty($_POST['zuschauer'])
    );
    if ($fehler !== null) ww_antwort(['ok' => false, 'fehler' => $fehler], 422);
    hs_save_now($roomId, 'nacht_modus', ($_POST['nacht'] ?? '') === 'host' ? 1 : 0);
    ww_antwort(['ok' => true]);
}

if ($action === 'nacht_modus') {
    if (!$isHost) ww_antwort(['ok' => false, 'fehler' => 'Nur der Host.'], 403);
    $modus = ($_POST['nacht'] ?? '') === 'host' ? 'host' : 'app';
    ww_set_game($roomId, ['nacht_modus' => $modus]);
    hs_save_now($roomId, 'nacht_modus', $modus === 'host' ? 1 : 0);
    ww_antwort(['ok' => true]);
}

if ($action === 'aktion') {
    if ($phase !== 'nacht') ww_antwort(['ok' => false, 'fehler' => 'Gerade ist keine Nacht.'], 409);

    $aktion = (string)($_POST['aktion'] ?? '');
    if (!in_array($aktion, ['wolf', 'seherin', 'hexe_heil', 'hexe_gift', 'hexe_pass'], true)) {
        ww_antwort(['ok' => false, 'fehler' => 'Unbekannte Aktion.'], 400);
    }
    $ziel = trim((string)($_POST['ziel'] ?? ''));
    $ziel = $ziel === '' ? null : $ziel;

    // Der Host darf im Host-Modus für andere handeln
    $als = trim((string)($_POST['als'] ?? ''));
    if ($als !== '') {
        if (!$isHost || $g['nacht_modus'] !== 'host') ww_antwort(['ok' => false, 'fehler' => 'Im Moment nicht erlaubt.'], 403);
        $actor = $als;
    } else {
        if ($g['nacht_modus'] === 'host' && !$isHost) ww_antwort(['ok' => false, 'fehler' => 'Der Host führt die Nacht.'], 403);
        $actor = $me;
    }

    $p = $byId[$actor] ?? null;
    if ($p === null || !(int)$p['lebt']) ww_antwort(['ok' => false, 'fehler' => 'Du bist nicht mehr im Spiel.'], 403);
    $rolle = $p['rolle'];

    $zielOk = $ziel !== null && isset($byId[$ziel]) && (int)$byId[$ziel]['lebt'] === 1;
    switch ($aktion) {
        case 'wolf':
            if ($rolle !== 'werwolf' || !$zielOk || $byId[$ziel]['rolle'] === 'werwolf') ww_antwort(['ok' => false, 'fehler' => 'Diese Wahl ist nicht erlaubt.'], 422);
            break;
        case 'seherin':
            if ($rolle !== 'seherin' || !$zielOk || $ziel === $actor) ww_antwort(['ok' => false, 'fehler' => 'Diese Wahl ist nicht erlaubt.'], 422);
            break;
        case 'hexe_heil':
            if ($rolle !== 'hexe' || (int)$p['hexe_heil'] !== 1 || !$zielOk) ww_antwort(['ok' => false, 'fehler' => 'Kein Heiltrank mehr.'], 422);
            break;
        case 'hexe_gift':
            if ($rolle !== 'hexe' || (int)$p['hexe_gift'] !== 1 || !$zielOk || $ziel === $actor) ww_antwort(['ok' => false, 'fehler' => 'Kein Gifttrank mehr.'], 422);
            break;
        case 'hexe_pass':
            if ($rolle !== 'hexe') ww_antwort(['ok' => false, 'fehler' => 'Nur die Hexe.'], 422);
            $ziel = null;
            break;
    }

    ww_aktion_speichern($roomId, $tag, $actor, $aktion, $ziel);

    // Sind alle dran, wird die Nacht sofort ausgewertet
    [$erledigt, $gesamt] = ww_fortschritt($roomId, $tag);
    $auto = false;
    if ($gesamt > 0 && $erledigt === $gesamt) {
        ww_nacht_auswerten($roomId);
        $auto = true;
    }
    ww_antwort(['ok' => true, 'auto' => $auto]);
}

if ($action === 'nacht_auswerten') {
    if (!$isHost) ww_antwort(['ok' => false, 'fehler' => 'Nur der Host.'], 403);
    if ($phase !== 'nacht') ww_antwort(['ok' => false, 'fehler' => 'Gerade ist keine Nacht.'], 409);
    ww_nacht_auswerten($roomId);
    ww_antwort(['ok' => true]);
}

if ($action === 'stimme') {
    if ($phase !== 'tag') ww_antwort(['ok' => false, 'fehler' => 'Gerade ist kein Tag.'], 409);
    $p = $byId[$me] ?? null;
    if ($p === null || !(int)$p['lebt']) ww_antwort(['ok' => false, 'fehler' => 'Du kannst nicht mehr abstimmen.'], 403);
    $ziel = trim((string)($_POST['ziel'] ?? ''));
    if ($ziel === '' || $ziel === $me || !isset($byId[$ziel]) || !(int)$byId[$ziel]['lebt']) {
        ww_antwort(['ok' => false, 'fehler' => 'Diese Person kannst du nicht wählen.'], 422);
    }
    db()->prepare('DELETE FROM kr_ww_stimmen WHERE room_id = ? AND tag = ? AND discord_id = ?')->execute([$roomId, $tag, $me]);
    db()->prepare('INSERT INTO kr_ww_stimmen (room_id, tag, discord_id, ziel) VALUES (?, ?, ?, ?)')->execute([$roomId, $tag, $me, $ziel]);
    ww_antwort(['ok' => true]);
}

if ($action === 'auszaehlen') {
    if (!$isHost) ww_antwort(['ok' => false, 'fehler' => 'Nur der Host.'], 403);
    if ($phase !== 'tag') ww_antwort(['ok' => false, 'fehler' => 'Gerade ist kein Tag.'], 409);
    ww_tag_auszaehlen($roomId);
    ww_antwort(['ok' => true]);
}

if ($action === 'ende') {
    if (!$isHost) ww_antwort(['ok' => false, 'fehler' => 'Nur der Host.'], 403);
    ww_ende($roomId);
    ww_antwort(['ok' => true]);
}

ww_antwort(['ok' => false, 'fehler' => 'Unbekannte Aktion.'], 400);
// Version 1.0
