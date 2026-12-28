<?php
// Version 1.62
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

$code = strtoupper($_GET['code'] ?? $_POST['code'] ?? '');
$st = db()->prepare('SELECT id, code, host_id, mode FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) die('Raum nicht gefunden. <a href="/lobby.php">Zurück</a>');
$isHost = kr_room_is_host((int)$room['id'], (string)$user['id'], (string)$room['host_id']);
$currentMode = $room['mode'] ?? 'points';

// --- MODUS WECHSELN (Muss VOR der Weiterleitung stehen!) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = $_POST['switch_mode'];
    if ($isHost && $newMode === 'werwolf' && mode_selectable('werwolf')) { db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?')->execute(['werwolf', $code]); header('Location: /modes/werwolf/werwolf.php?code=' . $code); exit; }
    if ($isHost && in_array($newMode, ['points', 'hearts', 'last_man_standing', 'eingestuhlt', 'dumm_drauf', 'werwolf', 'stadt_land_fluss', 'montagsmaler', 'wuerde_eher', 'zwei_wahrheiten', 'kategorien_bombe', 'imposter', 'stadt_land_luege', 'schaetz_imposter', 'meinungs_imposter', 'emoji_erklaerer', 'stille_post', 'speed_kopie'], true) && mode_selectable($newMode)) {
        db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?')->execute([$newMode, $code]);
        if ($newMode === 'stadt_land_fluss') { header('Location: /modes/stadt_land_fluss/slf.php?code=' . $code); exit; }
        if ($newMode === 'montagsmaler') { header('Location: /modes/montagsmaler/mm.php?code=' . $code); exit; }
        if ($newMode === 'wuerde_eher') { header('Location: /modes/wuerde_eher/wuerde_eher.php?code=' . $code); exit; }
        if ($newMode === 'zwei_wahrheiten') { header('Location: /modes/zwei_wahrheiten/zwl.php?code=' . $code); exit; }
        if ($newMode === 'kategorien_bombe') { header('Location: /modes/kategorien_bombe/kb.php?code=' . $code); exit; }
        if ($newMode === 'imposter') { header('Location: /modes/imposter/imp.php?code=' . $code); exit; }
        if ($newMode === 'stadt_land_luege') { header('Location: /modes/stadt_land_luege/slg.php?code=' . $code); exit; }
        if ($newMode === 'schaetz_imposter') { header('Location: /modes/schaetz_imposter/sch.php?code=' . $code); exit; }
        if ($newMode === 'meinungs_imposter') { header('Location: /modes/meinungs_imposter/mei.php?code=' . $code); exit; }
        if ($newMode === 'emoji_erklaerer') { header('Location: /modes/emoji_erklaerer/emo.php?code=' . $code); exit; }
        if ($newMode === 'stille_post') { header('Location: /modes/stille_post/sp.php?code=' . $code); exit; }
        if ($newMode === 'speed_kopie') { header('Location: /modes/speed_kopie/sk.php?code=' . $code); exit; }
        if ($newMode === 'last_man_standing') { header('Location: /modes/last_man_standing/lms.php?code=' . $code); exit; }
        if ($newMode === 'points') { header('Location: /modes/board/board.php?code=' . $code); exit; }
        elseif ($newMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . $code); exit; }
        elseif ($newMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . $code); exit; }
        else { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . $code); exit; }
    }
}

if ($currentMode !== 'eingestuhlt') {
    if ($currentMode === 'werwolf') { header('Location: /modes/werwolf/werwolf.php?code=' . $code); exit; }
if ($currentMode === 'stadt_land_fluss') { header('Location: /modes/stadt_land_fluss/slf.php?code=' . $code); exit; }
if ($currentMode === 'montagsmaler') { header('Location: /modes/montagsmaler/mm.php?code=' . $code); exit; }
if ($currentMode === 'wuerde_eher') { header('Location: /modes/wuerde_eher/wuerde_eher.php?code=' . $code); exit; }
if ($currentMode === 'zwei_wahrheiten') { header('Location: /modes/zwei_wahrheiten/zwl.php?code=' . $code); exit; }
if ($currentMode === 'kategorien_bombe') { header('Location: /modes/kategorien_bombe/kb.php?code=' . $code); exit; }
if ($currentMode === 'imposter') { header('Location: /modes/imposter/imp.php?code=' . $code); exit; }
if ($currentMode === 'stadt_land_luege') { header('Location: /modes/stadt_land_luege/slg.php?code=' . $code); exit; }
if ($currentMode === 'schaetz_imposter') { header('Location: /modes/schaetz_imposter/sch.php?code=' . $code); exit; }
if ($currentMode === 'meinungs_imposter') { header('Location: /modes/meinungs_imposter/mei.php?code=' . $code); exit; }
if ($currentMode === 'emoji_erklaerer') { header('Location: /modes/emoji_erklaerer/emo.php?code=' . $code); exit; }
if ($currentMode === 'stille_post') { header('Location: /modes/stille_post/sp.php?code=' . $code); exit; }
if ($currentMode === 'speed_kopie') { header('Location: /modes/speed_kopie/sk.php?code=' . $code); exit; }
    if ($currentMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . urlencode($code)); exit; }
    elseif ($currentMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . urlencode($code)); exit; }
    else { header('Location: /modes/board/board.php?code=' . urlencode($code)); exit; }
}

db()->prepare('
    INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()
')->execute([(int)$room['id'], $user['id'], $user['name'] ?? $user['username'], $user['avatar']]);
// Lehrkraft-Kachel (oben rechts im Spielfeld)
$hostSt = db()->prepare('SELECT username, avatar FROM kr_room_players WHERE room_id = ? AND discord_id = ?');
$hostSt->execute([(int)$room['id'], $room['host_id']]);
$host = $hostSt->fetch() ?: ['username' => 'Lehrkraft', 'avatar' => ''];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Eingeschult – <?= htmlspecialchars($code) ?></title>
    <style>
        body { margin: 0; padding: 20px; font-family: system-ui, sans-serif; color: #f2f2ee; min-height: 100vh;
            background-color: #16181e;
            background-image: linear-gradient(rgba(255,255,255,.05) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.05) 1px, transparent 1px);
            background-size: 28px 28px; }
        a { color: #bff0c9; }
        .board { border: none; border-radius: 0; padding: 0; background: transparent; box-shadow: none; }
        .head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        h1 { font-family: 'Comic Sans MS', cursive, system-ui; font-size: 30px; margin: 0; }
        h1.sign { display: inline-block; background: #2a2118; border: 8px solid #b8864b; border-radius: 6px; padding: 8px 20px; color: #ffe27a;
            transform: rotate(-2deg); box-shadow: 0 6px 16px rgba(0,0,0,.45); }
        .chalk { font-family: 'Comic Sans MS', cursive, system-ui; }
        .muted { opacity: .65; font-size: 14px; }
        .timer { font-size: 34px; font-weight: 900; color: #ffe27a; font-variant-numeric: tabular-nums; }
        .stage { position: relative; display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-top: 16px; }
        .stage .qbox { grid-column: span 2; margin: 0; min-height: 230px; position: relative; }
        .hostTile { min-height: 230px; padding-top: 44px; justify-content: flex-start; }
        .hostBar { position: absolute; top: 10px; left: 12px; display: flex; gap: 6px; }
        .hostBar button { padding: 4px 10px; font-size: 13px; margin: 0; border-radius: 8px; border: 2px solid #f2f2ee; background: #3f5a42; color: #fff; cursor: pointer; font-weight: bold; }
        .hostBar button.on { background: #3ddbc4; color: #1f1438; border-color: #3ddbc4; }
        .hostBody { width: 100%; flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; }
        .hostBody video { width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 12px; }
        .hostBody .live-cv, .hostBody .ans-img { max-width: 100%; margin: 0; }
        .schild-img { display: block; height: 30px; max-width: 150px; object-fit: contain; margin: 0 auto; }
        #schildPad .pad { width: 300px; max-width: 100%; background: #f7f3e8; background-image: linear-gradient(90deg, transparent 0 22px, #e7a0a0 22px 23px, transparent 23px); }
        .hostNav { display: flex; align-items: center; gap: 8px; font-size: 13px; }
        .hostNav button { margin: 0; padding: 2px 10px; }
        .signWrap { position: absolute; left: 66%; top: 36%; transform: translate(-50%, -50%) rotate(-3deg); z-index: 3; }
        .signWrap .sign { transform: none; white-space: nowrap; font-size: 26px; margin: 0; }
        .qbox { margin: 16px 0; padding: 24px; min-height: 160px; display: flex; flex-direction: column; align-items: center; justify-content: center;
            background: radial-gradient(ellipse at top, #3f6b4d, #2e5139 75%); border: 10px solid #b8864b; border-radius: 14px;
            box-shadow: inset 0 0 40px rgba(0,0,0,.45), 0 8px 20px rgba(0,0,0,.4); font-size: 26px; text-align: center; white-space: pre-wrap; }
        .qans { color: #ffe27a; font-size: 26px; margin-top: 14px; padding-bottom: 4px; border-bottom: 3px solid #ffe27a; }
        .btn { padding: 10px 16px; border: 2px solid #f2f2ee; border-radius: 10px; background: #3f5a42; color: #fff;
            font-weight: bold; cursor: pointer; font-size: 15px; margin: 4px; }
        .btn:disabled { opacity: .4; cursor: default; }
        .btn.red { background: #7a2b2b; } .btn.green { background: #2b7a4a; } .btn.gold { background: #8a6d12; }
        input[type=text] { padding: 10px; border-radius: 8px; border: 2px solid #f2f2ee; background: #26362a; color: #fff; font: inherit; width: min(480px, 90%); }
        .camBar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 14px; }
        .btn.cam { background: #3ddbc4; color: #1f1438; border-color: #3ddbc4; }
        .btn.cam.active { background: #ff3ea5; color: #fff; border-color: #ff3ea5; }
        .lkStatus { font-size: 14px; opacity: .8; }
        .arena { display: none; /* Kameraleiste ausgeblendet, die Kameras laufen über die Lehrkraft-Kachel */ grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px; margin-top: 12px; }
        .pcard { position: relative; border: 2px solid #f2f2ee88; border-radius: 10px; overflow: hidden; background: #15201a; aspect-ratio: 16 / 9; }
        .pcard.speaking { box-shadow: 0 0 0 3px #38d26b, 0 0 14px #38d26b; border-color: #38d26b; }
        .pcam { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; }
        .pcam video { width: 100%; height: 100%; object-fit: cover; }
        .pph { width: 42%; aspect-ratio: 1; border-radius: 50%; opacity: .9; }
        .pmic { position: absolute; top: 6px; left: 6px; background: rgba(0,0,0,.5); border-radius: 6px; padding: 2px 6px; font-size: 13px; }
        .pstate { position: absolute; top: 8px; right: 8px; width: 10px; height: 10px; border-radius: 50%; background: #f5a623; }
        .pstate.on { background: #38d26b; box-shadow: 0 0 6px #38d26b; }
        .pname { position: absolute; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,.55); padding: 4px 8px; font-size: 13px;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .padBox { margin: 10px 0; }
        .pad { display: block; width: min(600px, 95%); height: auto; background: #fff; border-radius: 8px; border: 3px solid #f2f2ee;
            touch-action: none; cursor: crosshair; margin: 6px 0; }
        .swatch { width: 28px; height: 28px; border-radius: 50%; border: 2px solid #fff; margin: 4px; cursor: pointer; padding: 0; }
        .live-cv { display: block; width: 100%; background: #fff; border-radius: 6px; margin-top: 6px; }
        .ans-img { display: block; width: 100%; max-width: 260px; border-radius: 6px; background: #fff; margin-top: 6px; }
        .players { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-top: 18px; }
        @media (max-width: 760px) { .stage { grid-template-columns: 1fr 1fr; } .signWrap { display: none; } .players { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 480px) { .stage { grid-template-columns: 1fr; } .stage .qbox, .hostTile { grid-column: auto; } .players { grid-template-columns: 1fr 1fr; } }
        .playersWrap { position: relative; margin-top: 18px; }
        .playersWrap .players { margin-top: 0; }
        .ruler { position: absolute; left: -30px; width: calc(100% + 60px); height: 70px; bottom: 4px; transform: rotate(-2.5deg); z-index: 0; pointer-events: none; filter: drop-shadow(0 4px 6px rgba(0,0,0,.35)); }
        .eraser { position: absolute; left: -12px; bottom: -28px; width: 84px; height: auto; z-index: 4; transform: rotate(-8deg); pointer-events: none; filter: drop-shadow(0 4px 6px rgba(0,0,0,.35)); }
        .pcam16 { width: 100%; aspect-ratio: 16 / 9; border-radius: 14px; overflow: hidden; background: #15201a; }
        .pcam16 video { width: 100%; height: 100%; object-fit: cover; }
        .dots { position: absolute; top: 10px; right: 12px; display: flex; gap: 5px; }
        .dots span { width: 12px; height: 12px; border-radius: 50%; border: 2px dashed #cfd6d0; }
        .dots span.on { background: #ff6b8a; border: 2px solid #fff; }
        .pl { position: relative; border: 6px solid var(--c, #f2f2ee); border-radius: 22px; padding: 18px 10px 30px; min-height: 190px; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #20262e; text-align: center; }
        .pl.me { box-shadow: 0 0 0 3px #ffe27a; }
        .pl { z-index: 1; }
        .players { position: relative; }
        .pl.reveal { background: #ffffff; min-height: 250px; justify-content: center; padding: 18px 14px 34px; }
        .pl.reveal:not(.camrev) > :not(.nametag):not(.ans):not(.ans-img):not(.mark) { display: none; }
        .pl.reveal.camrev > :not(.nametag):not(.ans):not(.ans-img):not(.mark):not(.pcam16) { display: none; }
        .pl.reveal.camrev { background: #20262e; }
        .pl.reveal.camrev > .pcam16 { display: block; width: 100%; }
        .pl.reveal.camrev .ans-img { width: 38%; max-width: 38%; margin-top: 10px; border: 3px solid #fff; }
        .pl.reveal.camrev .ans { color: #bff0c9; font-size: 20px; }
        .pl.reveal.camrev .mark { color: #ddd; }
        .pl.reveal .ans-img { display: block; width: 100%; max-width: none; height: auto; margin: 0; border-radius: 10px; }
        .pl.reveal .ans { color: #111; font-family: 'Comic Sans MS', cursive, system-ui; font-size: 26px; min-height: 0; }
        .pl.reveal .mark { color: #444; font-size: 13px; margin-top: 6px; }
        .nametag::before, .nametag::after { content: ''; position: absolute; top: -7px; width: 36px; height: 13px; background: rgba(230, 220, 190, .8); }
        .nametag::before { left: -10px; transform: rotate(-22deg); }
        .nametag::after { right: -10px; transform: rotate(22deg); }
        .nametag { position: absolute; left: 50%; bottom: -16px; transform: translateX(-50%) rotate(-1.5deg); max-width: 92%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            background: #f7f3e8; color: #222; padding: 4px 16px; font-weight: bold; font-family: 'Comic Sans MS', cursive, system-ui; border-radius: 2px;
            box-shadow: 0 2px 4px rgba(0,0,0,.35); background-image: linear-gradient(90deg, transparent 0 22px, #e7a0a0 22px 23px, transparent 23px); }
        .pl.out { opacity: .35; filter: grayscale(1); }
        .pl.ok { box-shadow: 0 0 0 3px #2b7a4a inset; }
        .pl.bad { box-shadow: 0 0 0 3px #7a2b2b inset; }
        .av { width: 64px; height: 64px; border-radius: 50%; border: 2px solid #f2f2ee; background: #15201a; }
        .lives { font-size: 20px; letter-spacing: 2px; margin: 4px 0; }
        .lives .on { color: #ff6b6b; } .lives .off { color: #555; }
        .ans { margin-top: 6px; font-size: 16px; min-height: 22px; color: #bff0c9; word-break: break-word; }
        .sm { font-size: 13px; opacity: .8; }
        .win { font-size: 40px; text-align: center; margin: 20px 0; color: #ffe27a; }
        .planes { position: fixed; inset: 0; pointer-events: none; overflow: hidden; z-index: 0; }
        .planes span { position: absolute; left: -60px; opacity: .18; animation-name: fly; animation-timing-function: linear; animation-iteration-count: infinite; }
        @keyframes fly { from { transform: translateX(0) rotate(-8deg); } to { transform: translateX(120vw) translateY(-40px) rotate(-8deg); } }
        .board { position: relative; z-index: 1; }
        .failOv { position: fixed; inset: 0; display: none; align-items: center; justify-content: center; flex-direction: column;
            background: rgba(20,10,10,.88); z-index: 50; font-family: 'Comic Sans MS', cursive, system-ui; text-align: center; }
        .failOv .big { font-size: 90px; font-weight: 900; color: #ff6b6b; }
        .failOv .sub { font-size: 24px; color: #f2f2ee; margin-top: 10px; }
        /* Ein-Seiten-Layout (Desktop): alles passt in die Fensterhöhe, die Spielerkarten füllen den Rest */
        @media (min-width: 761px) {
            html, body { height: 100%; overflow: hidden; }
            body { padding: 8px 12px; box-sizing: border-box; }
            .board { margin-top: 88px !important; height: calc(100vh - 104px) !important; display: flex; flex-direction: column; box-sizing: border-box; overflow: hidden; }
            .head .timer { font-size: 26px; }
            h1 { font-size: 24px; }
            #info { margin-top: 2px !important; font-size: 13px; }
            #teacher { margin-top: 2px !important; min-height: 0 !important; font-size: 14px; }
            .stage { flex: 0 0 auto; margin-top: 6px; gap: 12px; }
            .stage .qbox { height: 170px; min-height: 0; margin: 0; padding: 10px 16px; font-size: 20px; border-width: 8px; }
            .hostTile { height: 170px; min-height: 0; padding: 30px 8px 14px; }
            .hostBar button { padding: 2px 8px; font-size: 12px; }
            .hostBody video { width: auto; height: 100%; aspect-ratio: 16 / 9; }
            .signWrap .sign { font-size: 20px; }
            #controls .btn, #schildBox .btn, #padBox .btn, #sayBox .btn { padding: 5px 10px; font-size: 13px; margin: 2px; }
            .pad { width: min(340px, 90%); margin: 4px 0; }
            .padBox { margin: 4px 0; }
            #schildBox { margin-top: 6px !important; }
            #sayBox { margin-top: 6px !important; }
            .camBar { margin-top: 4px; gap: 8px; }
            .camBar .btn { padding: 5px 10px; font-size: 13px; }
            .playersWrap { flex: 1 1 auto; min-height: 0; margin: 8px 0 74px; display: flex; flex-direction: column; }
            .playersWrap .players { flex: 1 1 auto; min-height: 0; height: 100%; margin: 0; gap: 12px; grid-auto-rows: minmax(0, 1fr); }
            .pl { min-height: 0; min-width: 0; padding: 8px 8px 18px; border-width: 4px; border-radius: 16px; justify-content: flex-start; overflow: visible; }
            .pl.reveal { min-height: 0; padding: 8px 10px 18px; justify-content: center; }
            .pl .av { width: 38px; height: 38px; border-width: 2px; }
            .pl .sm { font-size: 12px; line-height: 1.25; }
            .pl .dots span { width: 9px; height: 9px; }
            .pl .live-cv { width: auto; height: 56px; max-width: 90%; margin-top: 4px; }
            .pl .ans-img { width: auto; height: 56px; max-width: 90%; margin-top: 4px; object-fit: contain; }
            .pl .ans { font-size: 14px; margin-top: 2px; min-height: 0; }
            .pl > .pcam16 { flex: 0 1 auto; width: 78%; max-height: 100%; min-height: 0; aspect-ratio: 16 / 9; height: auto; margin: 0 auto 4px; border-radius: 10px; }
            .pl.reveal .ans-img { width: auto; height: 100%; max-width: 100%; flex: 1 1 auto; min-height: 0; margin: 0; }
            .pl.reveal .ans { font-size: 20px; }
            .pl.reveal.camrev .ans-img { width: 38%; max-width: 38%; height: auto; flex: 0 0 auto; }
            .pl.reveal.camrev { position: relative; padding: 0; }
            .pl.reveal.camrev > .pcam16 { position: absolute; left: 6px; right: 6px; top: 6px; bottom: 14px; width: auto; height: auto; aspect-ratio: auto; margin: 0; border-radius: 10px; }
            .pl.reveal.camrev > .pcam16 video { height: 100%; }
            .pl.reveal.camrev > .mark { position: absolute; top: 12px; right: 12px; z-index: 3; background: rgba(0,0,0,.6); color: #fff; padding: 2px 8px; border-radius: 6px; margin: 0; }
            .pcam16 { position: relative; }
            .badges { position: absolute; top: 6px; left: 6px; z-index: 2; background: rgba(0,0,0,.6); color: #fff; border-radius: 10px; padding: 3px 9px; font-size: 15px; white-space: nowrap; }
            .nametag { font-size: 13px; padding: 2px 12px; bottom: -12px; }
            .ruler { height: 46px; bottom: -58px; }
            .eraser { width: 48px; bottom: -62px; left: 1%; }
            .schwamm { position: absolute; left: 58%; bottom: -14px; width: 120px; height: auto; z-index: 4; transform: rotate(6deg); pointer-events: none; filter: drop-shadow(0 4px 6px rgba(0,0,0,.35)); }
        }
        /* Host-Kachel: Kamera groß, Antwort klein oben rechts, Klick tauscht */
        .hostTile { position: relative; overflow: visible; padding: 8px !important; }
        .hostBody { position: absolute; inset: 8px 8px 20px 8px; display: flex; flex-direction: column; align-items: center; justify-content: center; margin: 0; gap: 4px; }
        .hostBody video { width: auto; height: 100%; max-width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 12px; }
        .hostBody .av { width: 80px; height: 80px; }
        .hostSmall { position: absolute; top: 12px; right: 12px; width: 34%; aspect-ratio: 4 / 3; background: #fff; border: 3px solid #111; border-radius: 6px; overflow: hidden; cursor: pointer; z-index: 3; display: flex; align-items: center; justify-content: center; box-shadow: 0 3px 8px rgba(0,0,0,.4); }
        .hostSmall video { width: 100%; height: 100%; object-fit: cover; }
        .hostSmall canvas { width: 100%; height: 100%; margin: 0; object-fit: contain; }
        .hostSmall .sm { color: #333; opacity: 1; font-size: 11px; }
        .hostAns { width: 100%; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .hostAns canvas, .hostAns img { max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; }
        .hostAns .hostNav { position: absolute; top: 6px; left: 10px; background: rgba(0,0,0,.45); border-radius: 8px; padding: 2px 6px; z-index: 2; }
        /* Host-Tausch auf Spielerkarten: Kamera/Antwort, kleines Feld oben rechts */
        .swapMain { position: absolute; left: 6px; right: 6px; top: 6px; bottom: 14px; display: flex; align-items: center; justify-content: center; }
        .swapMain > .pcam16 { width: 100%; height: 100%; aspect-ratio: auto; margin: 0; }
        .swapMain img, .swapMain canvas { max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; background: #fff; border-radius: 8px; }
        .swapMain .ans { font-size: 24px; color: #111; background: #fff; border-radius: 8px; padding: 8px; }
        .swapBox { position: absolute; top: 10px; right: 10px; width: 34%; aspect-ratio: 4 / 3; background: #fff; border: 3px solid #111; border-radius: 6px; overflow: hidden; cursor: pointer; z-index: 3; box-shadow: 0 3px 8px rgba(0,0,0,.4); }
        .swapBox > .pcam16 { width: 100%; height: 100%; aspect-ratio: auto; margin: 0; border-radius: 0; }
        .swapBox video, .swapMain video { height: 100%; object-fit: cover; }
        .swapBox canvas, .swapBox img { width: 100%; height: 100%; object-fit: contain; margin: 0; }
        .swapBox .ans { font-size: 12px; color: #111; padding: 4px; margin: 0; }
        /* Host: 16:9-Kamera etwas größer, Tafel und Host-Kachel bleiben gleich hoch, Spielerkarten bleiben sichtbar */
        @media (min-width: 761px) {
            .playersWrap { min-height: 200px; }
            .stage .qbox, .hostTile { height: 280px; }
            .pad { width: min(260px, 90%); }
        }
        .hostBody video { width: auto; height: 100%; max-width: 100%; aspect-ratio: 16 / 9; object-fit: cover; }
        .swapMain > .pcam16 { width: 78%; height: auto; max-height: 100%; aspect-ratio: 16 / 9; margin: 0 auto; }
        /* Hochkant-Kameras (Handy, 9:16) bleiben ganz sichtbar und werden nicht beschnitten */
        .hostBody video.portrait, .pcam16 video.portrait { width: auto; height: 100%; max-width: 100%; aspect-ratio: 9 / 16; object-fit: contain; display: block; margin: 0 auto; }
        /* Spicken: Zeichnung neben dem eigenen Feld, Anzeige auf der Karte */
        .padRow { display: flex; gap: 14px; align-items: flex-start; flex-wrap: wrap; }
        .padCol { flex: 0 1 auto; }
        .spyPanel { display: flex; flex-direction: column; gap: 8px; }
        .spyShot { background: rgba(255,255,255,.08); border-radius: 8px; padding: 6px; }
        .spyShot canvas { display: block; width: 240px; height: auto; background: #fff; border-radius: 6px; }
        .spyTag { color: #ffe27a; font-weight: bold; }
        /* Lehrer-Schreibtisch: Bücherstapel und Apfel neben der Lehrer-Kachel */
        .teacherDesk { position: absolute; right: 8px; bottom: -40px; display: flex; align-items: flex-end; gap: 6px; z-index: 4; pointer-events: none; }
        .teacherDesk[hidden] { display: none; }
        .teacherDesk .books { width: 110px; height: auto; filter: drop-shadow(0 4px 6px rgba(0,0,0,.35)); }
        .teacherDesk .apple { width: 52px; height: auto; filter: drop-shadow(0 4px 6px rgba(0,0,0,.35)); }
    </style>
</head>
<body>
<?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
<?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
<div class="planes" aria-hidden="true"></div>
<div class="failOv" id="fail"><div class="big">DURCHGEFALLEN</div><div class="sub" id="failSub">Schade. Setz dich hin.</div></div>
<div class="board" style="margin-top: 88px;">
    <div class="head">
        <span class="muted">Raum <?= htmlspecialchars($code) ?></span>
        <div id="status" class="chalk"></div>
        <div class="timer" id="timer"></div>
    </div>

    <div id="info" class="chalk muted" style="margin-top:8px"></div>
    <div id="teacher" class="chalk" style="margin-top:6px;min-height:24px;color:#ffe27a"></div>
    <div class="stage">
        <div class="qbox chalk" id="qbox">Lade …</div>
        <svg class="schwamm" viewBox="0 0 200 120" aria-hidden="true"><rect x="6" y="46" width="188" height="70" rx="10" fill="#f2d33a" stroke="#b08f12" stroke-width="3"/><circle cx="30" cy="84" r="3.2" fill="#d9b21c"/><circle cx="56" cy="99" r="4" fill="#d9b21c"/><circle cx="82" cy="78" r="3" fill="#d9b21c"/><circle cx="106" cy="104" r="4.2" fill="#d9b21c"/><circle cx="132" cy="86" r="3" fill="#d9b21c"/><circle cx="160" cy="102" r="4" fill="#d9b21c"/><circle cx="46" cy="112" r="2.6" fill="#d9b21c"/><circle cx="122" cy="116" r="2.6" fill="#d9b21c"/><circle cx="176" cy="80" r="3.2" fill="#d9b21c"/><circle cx="18" cy="100" r="2.6" fill="#d9b21c"/><circle cx="92" cy="116" r="2.6" fill="#d9b21c"/><circle cx="150" cy="70" r="2.4" fill="#d9b21c"/><rect x="4" y="16" width="192" height="44" rx="9" fill="#1f6b3f" stroke="#124a2a" stroke-width="3"/><path d="M14 26 L60 26 M70 40 L120 40 M130 28 L186 28 M30 50 L90 50 M110 52 L176 52" stroke="#3f8f5f" stroke-width="2" stroke-linecap="round" opacity=".6"/></svg>
        <div class="pl hostTile" id="hostTile" style="--c:#f2f2ee">
            <div class="hostBody" id="hostBody"></div>
            <div class="nametag" id="hostNametag"><?= htmlspecialchars($host['username']) ?></div>
        </div>
        <div class="teacherDesk" id="teacherDesk" hidden><svg class="books" viewBox="0 0 120 90" aria-hidden="true"><rect x="4" y="66" width="108" height="20" rx="3" fill="#c94444" stroke="#7a1f1f" stroke-width="2"/><rect x="8" y="68" width="92" height="16" fill="#f2d7b5"/><rect x="8" y="50" width="104" height="16" rx="3" fill="#6d4fb0" stroke="#3f2a6b" stroke-width="2"/><rect x="12" y="52" width="88" height="12" fill="#f2d7b5"/><rect x="6" y="34" width="106" height="16" rx="3" fill="#e0883a" stroke="#8a4a14" stroke-width="2"/><rect x="10" y="36" width="90" height="12" fill="#f2d7b5"/><rect x="14" y="10" width="96" height="24" rx="3" fill="#e25a52" stroke="#8a2a25" stroke-width="2"/><rect x="18" y="26" width="88" height="6" fill="#f2d7b5"/></svg><svg class="apple" viewBox="0 0 60 64" aria-hidden="true"><path d="M30 20 C12 10 2 26 4 40 C6 56 18 62 30 58 C42 62 54 56 56 40 C58 26 48 10 30 20 Z" fill="#d62a2a" stroke="#8a1212" stroke-width="2"/><ellipse cx="18" cy="34" rx="4" ry="8" fill="#fff" opacity=".5"/><path d="M30 20 Q31 12 36 8" stroke="#6b4a1e" stroke-width="3" fill="none" stroke-linecap="round"/><ellipse cx="41" cy="11" rx="7" ry="4" fill="#3fa34d" stroke="#23642c" stroke-width="1.5"/></svg></div>
        <div class="signWrap"><h1 class="sign">Eingeschult!</h1></div>
    </div>

    <div id="camZoom" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.85); z-index:999; align-items:center; justify-content:center; flex-direction:column; padding:16px; box-sizing:border-box;">
        <div id="camZoomName" style="color:#fff; font-size:20px; margin-bottom:10px"></div>
        <div id="camZoomBox" style="background:#000; border-radius:12px; overflow:hidden; width:min(90vw, 142vh); aspect-ratio:16 / 9"></div>
        <button id="camZoomClose" class="btn" type="button" style="margin-top:12px">Schließen</button>
    </div>
    <div id="controls" class="chalk"></div>
    <div id="schildBox" class="chalk" style="display:none;margin-top:12px">
        <div id="schildInfo" class="sm"></div>
        <div id="schildBtns" style="margin-top:6px"></div>
        <div id="schildPad"></div>
    </div>
    <div id="padBox" class="padBox chalk" style="display:none"></div>
    <div id="sayBox" class="chalk" style="margin-top:12px"></div>

    <div class="camBar">
        <button class="btn cam" id="camBtn" type="button">Kamera an</button>
        <button class="btn cam" id="micBtn" type="button">Mikrofon an</button>
        <span class="lkStatus" id="lkStatus"></span>
    </div>
    <div class="arena" id="arena"></div>

    <div class="playersWrap">
        <svg class="ruler" viewBox="0 0 1000 70" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="rulerGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f1c08d"/><stop offset="1" stop-color="#c7834a"/></linearGradient></defs><rect x="2" y="4" width="996" height="62" rx="6" fill="url(#rulerGrad)" stroke="#7a4a22" stroke-width="2"/><line x1="5" y1="8" x2="5" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="10" y1="8" x2="10" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="15" y1="8" x2="15" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="20" y1="8" x2="20" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="25" y1="8" x2="25" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="30" y1="8" x2="30" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="35" y1="8" x2="35" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="40" y1="8" x2="40" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="45" y1="8" x2="45" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="50" y1="8" x2="50" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="55" y1="8" x2="55" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="60" y1="8" x2="60" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="65" y1="8" x2="65" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="70" y1="8" x2="70" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="75" y1="8" x2="75" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="80" y1="8" x2="80" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="85" y1="8" x2="85" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="90" y1="8" x2="90" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="95" y1="8" x2="95" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="100" y1="8" x2="100" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="105" y1="8" x2="105" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="110" y1="8" x2="110" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="115" y1="8" x2="115" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="120" y1="8" x2="120" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="125" y1="8" x2="125" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="130" y1="8" x2="130" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="135" y1="8" x2="135" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="140" y1="8" x2="140" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="145" y1="8" x2="145" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="150" y1="8" x2="150" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="155" y1="8" x2="155" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="160" y1="8" x2="160" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="165" y1="8" x2="165" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="170" y1="8" x2="170" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="175" y1="8" x2="175" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="180" y1="8" x2="180" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="185" y1="8" x2="185" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="190" y1="8" x2="190" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="195" y1="8" x2="195" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="200" y1="8" x2="200" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="205" y1="8" x2="205" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="210" y1="8" x2="210" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="215" y1="8" x2="215" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="220" y1="8" x2="220" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="225" y1="8" x2="225" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="230" y1="8" x2="230" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="235" y1="8" x2="235" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="240" y1="8" x2="240" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="245" y1="8" x2="245" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="250" y1="8" x2="250" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="255" y1="8" x2="255" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="260" y1="8" x2="260" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="265" y1="8" x2="265" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="270" y1="8" x2="270" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="275" y1="8" x2="275" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="280" y1="8" x2="280" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="285" y1="8" x2="285" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="290" y1="8" x2="290" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="295" y1="8" x2="295" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="300" y1="8" x2="300" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="305" y1="8" x2="305" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="310" y1="8" x2="310" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="315" y1="8" x2="315" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="320" y1="8" x2="320" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="325" y1="8" x2="325" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="330" y1="8" x2="330" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="335" y1="8" x2="335" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="340" y1="8" x2="340" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="345" y1="8" x2="345" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="350" y1="8" x2="350" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="355" y1="8" x2="355" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="360" y1="8" x2="360" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="365" y1="8" x2="365" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="370" y1="8" x2="370" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="375" y1="8" x2="375" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="380" y1="8" x2="380" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="385" y1="8" x2="385" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="390" y1="8" x2="390" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="395" y1="8" x2="395" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="400" y1="8" x2="400" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="405" y1="8" x2="405" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="410" y1="8" x2="410" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="415" y1="8" x2="415" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="420" y1="8" x2="420" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="425" y1="8" x2="425" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="430" y1="8" x2="430" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="435" y1="8" x2="435" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="440" y1="8" x2="440" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="445" y1="8" x2="445" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="450" y1="8" x2="450" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="455" y1="8" x2="455" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="460" y1="8" x2="460" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="465" y1="8" x2="465" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="470" y1="8" x2="470" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="475" y1="8" x2="475" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="480" y1="8" x2="480" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="485" y1="8" x2="485" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="490" y1="8" x2="490" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="495" y1="8" x2="495" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="500" y1="8" x2="500" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="505" y1="8" x2="505" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="510" y1="8" x2="510" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="515" y1="8" x2="515" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="520" y1="8" x2="520" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="525" y1="8" x2="525" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="530" y1="8" x2="530" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="535" y1="8" x2="535" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="540" y1="8" x2="540" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="545" y1="8" x2="545" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="550" y1="8" x2="550" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="555" y1="8" x2="555" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="560" y1="8" x2="560" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="565" y1="8" x2="565" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="570" y1="8" x2="570" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="575" y1="8" x2="575" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="580" y1="8" x2="580" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="585" y1="8" x2="585" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="590" y1="8" x2="590" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="595" y1="8" x2="595" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="600" y1="8" x2="600" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="605" y1="8" x2="605" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="610" y1="8" x2="610" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="615" y1="8" x2="615" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="620" y1="8" x2="620" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="625" y1="8" x2="625" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="630" y1="8" x2="630" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="635" y1="8" x2="635" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="640" y1="8" x2="640" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="645" y1="8" x2="645" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="650" y1="8" x2="650" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="655" y1="8" x2="655" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="660" y1="8" x2="660" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="665" y1="8" x2="665" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="670" y1="8" x2="670" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="675" y1="8" x2="675" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="680" y1="8" x2="680" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="685" y1="8" x2="685" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="690" y1="8" x2="690" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="695" y1="8" x2="695" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="700" y1="8" x2="700" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="705" y1="8" x2="705" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="710" y1="8" x2="710" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="715" y1="8" x2="715" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="720" y1="8" x2="720" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="725" y1="8" x2="725" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="730" y1="8" x2="730" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="735" y1="8" x2="735" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="740" y1="8" x2="740" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="745" y1="8" x2="745" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="750" y1="8" x2="750" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="755" y1="8" x2="755" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="760" y1="8" x2="760" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="765" y1="8" x2="765" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="770" y1="8" x2="770" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="775" y1="8" x2="775" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="780" y1="8" x2="780" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="785" y1="8" x2="785" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="790" y1="8" x2="790" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="795" y1="8" x2="795" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="800" y1="8" x2="800" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="805" y1="8" x2="805" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="810" y1="8" x2="810" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="815" y1="8" x2="815" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="820" y1="8" x2="820" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="825" y1="8" x2="825" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="830" y1="8" x2="830" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="835" y1="8" x2="835" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="840" y1="8" x2="840" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="845" y1="8" x2="845" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="850" y1="8" x2="850" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="855" y1="8" x2="855" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="860" y1="8" x2="860" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="865" y1="8" x2="865" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="870" y1="8" x2="870" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="875" y1="8" x2="875" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="880" y1="8" x2="880" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="885" y1="8" x2="885" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="890" y1="8" x2="890" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="895" y1="8" x2="895" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="900" y1="8" x2="900" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="905" y1="8" x2="905" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="910" y1="8" x2="910" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="915" y1="8" x2="915" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="920" y1="8" x2="920" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="925" y1="8" x2="925" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="930" y1="8" x2="930" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="935" y1="8" x2="935" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="940" y1="8" x2="940" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="945" y1="8" x2="945" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="950" y1="8" x2="950" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="955" y1="8" x2="955" y2="26" stroke="#5a3317" stroke-width="1.4"/><line x1="960" y1="8" x2="960" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="965" y1="8" x2="965" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="970" y1="8" x2="970" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="975" y1="8" x2="975" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="980" y1="8" x2="980" y2="19" stroke="#5a3317" stroke-width="1.4"/><line x1="985" y1="8" x2="985" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="990" y1="8" x2="990" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="995" y1="8" x2="995" y2="14" stroke="#5a3317" stroke-width="1.4"/><line x1="1000" y1="8" x2="1000" y2="14" stroke="#5a3317" stroke-width="1.4"/><text x="5" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">0</text><text x="55" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">1</text><text x="105" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">2</text><text x="155" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">3</text><text x="205" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">4</text><text x="255" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">5</text><text x="305" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">6</text><text x="355" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">7</text><text x="405" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">8</text><text x="455" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">9</text><text x="505" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">10</text><text x="555" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">11</text><text x="605" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">12</text><text x="655" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">13</text><text x="705" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">14</text><text x="755" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">15</text><text x="805" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">16</text><text x="855" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">17</text><text x="905" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">18</text><text x="955" y="48" font-size="15" text-anchor="middle" fill="#3a2212" font-family="Arial, sans-serif">19</text></svg>
<svg class="eraser" viewBox="0 0 120 150" aria-hidden="true"><path d="M28 22 Q60 2 92 22 L102 128 Q60 152 20 128 Z" fill="#e8642c" stroke="#8a2e10" stroke-width="3"/><path d="M28 22 Q60 2 92 22 L95 58 Q60 46 25 58 Z" fill="#6f9bb5" stroke="#3d5f78" stroke-width="2"/><ellipse cx="46" cy="40" rx="10" ry="12" fill="#fff" stroke="#222" stroke-width="2"/><ellipse cx="74" cy="38" rx="10" ry="12" fill="#fff" stroke="#222" stroke-width="2"/><circle cx="48" cy="43" r="4.5" fill="#2d3ea8"/><circle cx="76" cy="41" r="4.5" fill="#2d3ea8"/><path d="M44 82 Q60 102 76 82 Z" fill="#5a1a08" stroke="#5a1a08" stroke-width="2" stroke-linejoin="round"/></svg>
        <div class="players" id="players"></div>
    </div>
    <div class="chalk" id="winner"></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.js"></script>
<script>
const code = <?= json_encode($code) ?>;
const isHost = <?= json_encode($isHost) ?>;
const myId = <?= json_encode($user['id']) ?>;
const HOST_AVATAR = <?= json_encode((string)($host['avatar'] ?? '')) ?>;
const HOST_NAME = <?= json_encode((string)$host['username']) ?>;
const IS_TEST = <?= json_encode(!empty($user['test'])) ?>;
const kiEiAsked = {};

// KI-Testspieler: beantwortet die Frage einmal pro Runde, wenn das Testkonto noch im Spiel ist
// Testkonto malt seine Antwort live: erst die Striche (ei_api draw), dann das fertige Bild (ei_api answer)
async function kiEiPlay(who, s) {
    const extra = who ? { as: who } : {};
    const r = await fetch('/modes/eingestuhlt/ki_testspieler.php' + (who ? '?as=' + encodeURIComponent(who) : ''), { method: 'POST', body: new URLSearchParams({ code }), cache: 'no-store' });
    const j = await r.json();
    if (!j.ok) return;
    const segs = j.strokes || [];
    for (let i = 0; i < segs.length; i += 8) {
        if (!S || S.phase !== 'ask' || S.round !== s.round) return;
        await fetch('ei_api.php', { method: 'POST', body: new URLSearchParams({ code, action: 'draw', data: JSON.stringify(segs.slice(i, i + 8)), ...extra }), cache: 'no-store' });
        await new Promise(res => setTimeout(res, 150));
    }
    if (!S || S.phase !== 'ask' || S.round !== s.round) return;
    await fetch('ei_api.php', { method: 'POST', body: new URLSearchParams({ code, action: 'answer', answer: j.image, ...extra }), cache: 'no-store' });
}

async function kiEi(s) {
    if (!s || s.phase !== 'ask') return;
    // Host: eigene Testkonten im Raum spielen mit (Developer-Modus); Testkonto selbst: nur sich selbst
    if (isHost) {
        for (const who of (window.DEV_TESTS || [])) {
            const key = s.round + '|' + s.mode + '|' + who;
            if (kiEiAsked[key]) continue;
            kiEiAsked[key] = true;
            setTimeout(() => kiEiPlay(who, s).catch(() => {}), 2000 + Math.random() * 3000);
        }
        return;
    }
    if (!IS_TEST || !s.me || s.me.out || s.me.answered) return;
    const key = s.round + '|' + s.mode;
    if (kiEiAsked[key]) return;
    kiEiAsked[key] = true;
    setTimeout(() => kiEiPlay(null, s).catch(() => {}), 2000 + Math.random() * 3000);
}
const $ = (id) => document.getElementById(id);
let S = null;
let marks = {};           
let markRound = null;

const PHASE = { lobby: 'Warten auf Start', ask: 'Frage läuft', reveal: 'Aufgedeckt', result: 'Ergebnis', over: 'Ende' };

async function api(action, data = {}) {
    const body = new URLSearchParams({ code, action, ...data });
    const res = await fetch('ei_api.php', { method: 'POST', body, cache: 'no-store' });
    if (!res.ok) {
        const j = await res.json().catch(() => ({}));
        alert(errorText(j.error));
    }
    load();
    return res.ok;
}

function errorText(e) {
    return ({
        running: 'Das Spiel läuft schon.', few: 'Mindestens 2 Spieler nötig.', noquestion: 'Keine passende Frage mehr übrig.',
        noactive: 'Gerade nicht möglich.', timeup: 'Die Zeit ist um.', out: 'Du bist raus.', nojoker: 'Kein Spicker-Joker mehr.',
        input: 'Ungültige Eingabe.', host: 'Nur der Host darf das.',
    })[e] || 'Fehler.';
}

function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }
function btn(label, cls, fn, disabled = false) { const b = el('button', 'btn ' + (cls || ''), label); b.type = 'button'; b.disabled = disabled; b.onclick = fn; return b; }

// Nur neu aufbauen, wenn sich der Stand ändert: sonst verschwinden Knöpfe, während man klickt
let lastSig = '';
async function load() {
    try {
        const res = await fetch('ei_api.php?code=' + encodeURIComponent(code) + '&after=' + lastStroke, { cache: 'no-store' });
        if (res.ok) {
            S = await res.json();
            const sig = JSON.stringify({ ...S, secondsLeft: S.secondsLeft === 0 ? 0 : null, strokes: null });
            if (sig !== lastSig) {
                lastSig = sig;
                draw();
            } else {
                $('timer').textContent = S.phase === 'ask' && S.secondsLeft !== null ? S.secondsLeft + ' s' : '';
                syncStrokes();
            }
            kiEi(S);
        }
    } catch (e) {}
    setTimeout(load, 1000);
}

function draw() {
    if (!S) return;

    $('status').textContent = PHASE[S.phase] || '';
    if (S.mode === 'rapid') {
        $('info').textContent = `Finale: Schnellfeuer ${S.round} von ${S.rapidTotal}`;
    } else if (S.class) {
        $('info').textContent = `Klasse ${S.class} · ${S.fach} · ${S.punkte} Punkte · Runde ${S.round}`;
    } else {
        $('info').textContent = '';
    }
    // Host: Hinweis, wenn Plätze mangels Fragen übersprungen wurden
    if (S.hinweis) $('info').textContent += (($('info').textContent ? ' · ' : '') + S.hinweis);

    $('timer').textContent = S.phase === 'ask' && S.secondsLeft !== null ? S.secondsLeft + ' s' : '';

    const q = $('qbox');
    if (S.question) {
        q.innerHTML = '';
        q.append(el('div', '', S.question.text));
        if (S.question.answer) q.append(el('div', 'qans', 'Lösung: ' + S.question.answer));
    } else if (S.phase === 'lobby') {
        q.textContent = isHost ? 'Alle Spieler im Raum? Dann Spiel starten.' : 'Warte, bis der Host startet.';
    } else if (S.phase === 'over') {
        q.textContent = 'Spiel vorbei.';
    } else {
        q.textContent = '';
    }

    drawControls();
    updatePad();
    syncStrokes();
    drawSpy();
    drawPlayers();
    drawHostTile();
    drawSchild();
    if (isHost && S.phase === 'ask' && S.secondsLeft === 0 && !autoRev) { autoRev = true; api('reveal'); }
    if (S.phase !== 'ask') autoRev = false;
    fx();

    $('winner').textContent = S.winner ? '🏆 ' + S.winner + ' gewinnt das Finale!' : '';
    $('winner').className = S.winner ? 'win' : 'chalk';
}

function drawControls() {
    const c = $('controls');
    c.innerHTML = '';
    if (!isHost) {
        const me = S.me;
        if (me && me.out) {
            c.append(el('div', 'sm', 'Du bist durchgefallen. Zuschauen ist jetzt angesagt.'));
        }
        return;
    }

    if (S.phase === 'lobby' || S.phase === 'over') {
        c.append(el('div', 'sm', 'Bei Sechsen:'));
        c.append(btn('Sechsen zählen', sechsModus === 'zaehlen' ? 'green' : '', () => { sechsModus = 'zaehlen'; draw(); }));
        c.append(btn('Nach 3 Sechsen kick', sechsModus === 'kick' ? 'green' : '', () => { sechsModus = 'kick'; draw(); }));
        c.append(btn(S.phase === 'over' ? 'Neues Spiel' : 'Spiel starten', 'gold', () => api('start', { sechs: sechsModus })));
    }
    if (S.phase === 'ask') {
        c.append(btn('Aufdecken', 'gold', () => api('reveal')));
    }
    if (S.phase === 'reveal') {
        c.append(el('div', 'sm', 'Richtige Antworten anklicken, dann auswerten.'));
        c.append(revealCamBtn());
        const row = el('div');
        const list = S.players.filter(p => !p.out && p.answered);
        for (const p of list) {
            if (!(p.id in marks)) marks[p.id] = false;
        }
        const pick = el('div', 'row');
        for (const p of list) {
            const b = btn((marks[p.id] ? '✓ ' : '✗ ') + p.name, marks[p.id] ? 'green' : 'red', () => {
                marks[p.id] = !marks[p.id]; draw();
            });
            pick.append(b);
        }
        row.append(pick);
        c.append(row);
        c.append(btn('Auswerten', 'gold', () => {
            const ids = Object.keys(marks).filter(k => marks[k]).join(',');
            marks = {};
            api('mark', { correct: ids });
        }));
    }
    if (S.phase === 'result') {
        c.append(revealCamBtn());
        c.append(btn('Nächste Runde', 'green', () => api('next')));
    }
    if (S.phase === 'ask' || S.phase === 'reveal' || S.phase === 'result') {
        c.append(btn('Spiel abbrechen', 'red', () => { if (confirm('Spiel beenden?')) api('reset'); }));
    }
}

let sechsModus = 'kick';

function revealCamBtn() {
    return btn(S.camReveal ? 'Antwort per Cam: an' : 'Antwort per Cam: aus', S.camReveal ? 'green' : 'gold', () => api('camreveal', { on: S.camReveal ? '0' : '1' }));
}

function drawSpy() {
    const box = $('sayBox');
    box.innerHTML = '';
    if (isHost || !S.me) return;

    if (S.phase === 'ask' && S.mySpyCanUse) {
        box.append(el('div', 'sm', `🕵 Spicker-Joker: ${S.me.joker} übrig (Sechsen: ${S.me.sixes} von 3)`));
        const row = el('div', 'row');
        for (const p of S.players) {
            if (p.isMe || p.out) continue;
            row.append(btn('Bei ' + p.name + ' schauen', 'gold', () => api('spy', { target: p.id }), p.spiedByMe));
        }
        box.append(row);
    }
    const spied = S.players.filter(p => p.spiedByMe);
    for (const p of spied) {
        const row = el('div', 'row');
        row.append(el('div', 'sm', `👀 Du schaust bei ${p.name} – zeichne es selbst ab`));
        box.append(row);
    }
}

// Rahmenfarben der Spieler (blau, rot, orange, lila, gelb, grün)
const PLAYER_COLORS = ['#3b6fe0', '#e03b3b', '#f08a24', '#8b4fd6', '#f2c230', '#33b25a'];

// ---------- Namensschild malen (Lobby) ----------
let schildCv = null, schildCtx = null, schildDown = false, schildLast = null, schildTarget = null, schildKey = null;
// Pro Spieler merken, ob gerade gemalt wird (true) oder das gespeicherte Schild nur angezeigt wird (false)
const schildEdit = {};
let schildUndo = [];

// Vor jedem Strich den Stand merken, damit man zurückgehen kann
function schildSnap() {
    schildUndo.push(schildCtx.getImageData(0, 0, schildCv.width, schildCv.height));
    if (schildUndo.length > 40) schildUndo.shift();
}

function schildBack() {
    const im = schildUndo.pop();
    if (im) schildCtx.putImageData(im, 0, 0);
}

// Transparent statt weiß: das Schild wird direkt auf das Papier geschrieben
function clearSchild() {
    schildCtx.clearRect(0, 0, schildCv.width, schildCv.height);
}

function initSchild() {
    schildCv = el('canvas', 'pad');
    schildCv.width = 300;
    schildCv.height = 100;
    schildCtx = schildCv.getContext('2d');
    const pos = (e) => {
        const r = schildCv.getBoundingClientRect();
        return { x: (e.clientX - r.left) * schildCv.width / r.width, y: (e.clientY - r.top) * schildCv.height / r.height };
    };
    schildCv.addEventListener('pointerdown', (e) => { schildSnap(); schildDown = true; schildLast = pos(e); schildCv.setPointerCapture(e.pointerId); });
    schildCv.addEventListener('pointermove', (e) => {
        if (!schildDown) return;
        const p = pos(e);
        schildCtx.strokeStyle = '#111111';
        schildCtx.lineWidth = 6;
        schildCtx.lineCap = 'round';
        schildCtx.beginPath();
        schildCtx.moveTo(schildLast.x, schildLast.y);
        schildCtx.lineTo(p.x, p.y);
        schildCtx.stroke();
        schildLast = p;
    });
    const up = () => { schildDown = false; };
    schildCv.addEventListener('pointerup', up);
    schildCv.addEventListener('pointercancel', up);
    clearSchild();
}

// Nur Infotext und Knöpfe werden bei jedem Status neu gebaut, das Zeichenfeld bleibt stehen
function drawSchild() {
    const box = $('schildBox');
    const offen = S && (S.phase === 'lobby' || S.phase === 'over');
    box.style.display = offen ? 'block' : 'none';
    if (!offen) return;
    if (!schildCv) initSchild();
    const pad = $('schildPad');
    if (schildCv.parentNode !== pad) pad.append(schildCv);

    const target = schildTarget || myId;
    if (schildKey !== target) { schildKey = target; clearSchild(); schildUndo = []; }

    const mine = target === myId;
    const other = S.players.find(p => p.id === target);
    const gespeichert = mine ? (isHost ? S.hostSchild : (S.me && S.me.schild)) : (other && other.schild);
    // Gespeichert: nur Text und "Neu malen", das Malfeld ist ausgeblendet
    const malen = schildEdit[target] !== undefined ? schildEdit[target] : !gespeichert;
    const info = $('schildInfo');
    const name = mine ? 'Dein Namensschild' : 'Namensschild von ' + (other ? other.name : '?');
    info.textContent = malen
        ? name + (gespeichert ? ' (wird geändert)' : ' (noch nicht gemalt)')
        : name + ' (gespeichert)';
    $('schildPad').style.display = malen ? '' : 'none';

    const btns = $('schildBtns');
    btns.innerHTML = '';
    if (isHost) {
        btns.append(btn('Mein Schild', mine ? 'green' : '', () => { schildTarget = null; drawSchild(); }));
        for (const p of S.players) {
            btns.append(btn(p.name + (p.schild ? ' ✓' : ''), p.schild ? '' : 'gold', () => { schildTarget = p.id; drawSchild(); }));
        }
    }
    if (malen) {
        btns.append(btn('↶ Zurück', '', () => schildBack()));
        btns.append(btn('Speichern', 'green', () => {
            schildEdit[target] = false;
            api('schild', { data: schildCv.toDataURL('image/png'), for: String(target) });
            drawSchild();
        }));
    } else {
        btns.append(btn('Neu malen', '', () => { schildEdit[target] = true; drawSchild(); }));
    }
}

// ---------- Lehrkraft-Kachel: Kamera oder Antwort ----------
let hostView = 'cam';
let hostAnsIdx = 0;
let hostVideo = null;

function dropHostVideo() {
    if (!hostVideo) return;
    try { hostVideo.track.detach(hostVideo.el); } catch (e) {}
    hostVideo = null;
}

// Eigenes Videoelement für die Kachel, damit die Arena ihres nicht verliert
function hostCamEl(track) {
    if (!track) { dropHostVideo(); return null; }
    if (hostVideo && hostVideo.sid === track.sid) return hostVideo.el;
    dropHostVideo();
    const v = track.attach();
    v.playsInline = true;
    v.muted = true;
    v.style.transform = 'scaleX(-1)';
    v.addEventListener('loadedmetadata', () => v.classList.toggle('portrait', v.videoHeight > v.videoWidth));
    hostVideo = { sid: track.sid, el: v, track };
    return v;
}

// Kopie einer Live-Zeichnung, weil das Original in der Spielerkarte steckt
function copyCanvas(src) {
    const c = el('canvas', 'live-cv');
    c.width = src.width;
    c.height = src.height;
    c.getContext('2d').drawImage(src, 0, 0);
    return c;
}

function drawHostTile() {
    const td = $('teacherDesk');
    if (td) td.hidden = !isHost;
    if (!S || !$('hostTile')) return;
    if (!isHost) hostView = 'cam';
    const hn = $('hostNametag');
    if (hn) {
        const sig = S.hostSchild || HOST_NAME;
        if (hn.dataset.sig !== sig) {
            hn.dataset.sig = sig;
            hn.textContent = '';
            if (S.hostSchild) {
                const im = el('img', 'schild-img');
                im.src = S.hostSchild;
                im.alt = HOST_NAME;
                hn.append(im);
            } else {
                hn.textContent = HOST_NAME;
            }
        }
    }
    const body = $('hostBody');
    body.innerHTML = '';
    body.append(camContent());
}

function camContent() {
    const video = hostCamEl(mediaFor(myId).track);
    if (video) return video;
    if (HOST_AVATAR) {
        const img = el('img', 'av');
        img.src = HOST_AVATAR;
        img.alt = '';
        return img;
    }
    return el('div', 'sm', 'Keine Kamera');
}

// ---------- Host: Kamera eines Spielers groß ansehen ----------
let zoomTrack = null, zoomEl = null;
function closeZoom() {
    if (zoomTrack && zoomEl) { try { zoomTrack.detach(zoomEl); } catch (e) {} }
    zoomTrack = null;
    zoomEl = null;
    $('camZoomBox').innerHTML = '';
    $('camZoom').style.display = 'none';
}
function openZoom(id, name) {
    const track = mediaFor(id).track;
    if (!track) return;
    closeZoom();
    const v = track.attach();
    v.playsInline = true;
    v.muted = true;
    v.autoplay = true;
    v.style.cssText = 'width:100%; height:100%; object-fit:contain; display:block';
    v.addEventListener('loadedmetadata', () => {
        const hoch = v.videoHeight > v.videoWidth;
        const box = $('camZoomBox');
        box.style.aspectRatio = hoch ? '9 / 16' : '16 / 9';
        box.style.width = hoch ? 'min(45vh, 90vw)' : 'min(90vw, 142vh)';
    });
    $('camZoomBox').append(v);
    $('camZoomName').textContent = name;
    $('camZoom').style.display = 'flex';
    zoomTrack = track;
    zoomEl = v;
}
$('camZoomClose').addEventListener('click', closeZoom);
$('camZoom').addEventListener('click', (e) => { if (e.target === $('camZoom')) closeZoom(); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeZoom(); });

// Strg+Z (Cmd+Z am Mac) macht den letzten Strich am Namensschild rückgängig
document.addEventListener('keydown', (e) => {
    if (!((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z')) return;
    if (!schildCv || $('schildBox').style.display === 'none') return;
    if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) return;
    e.preventDefault();
    schildBack();
});

// Host: auf Spielerkarten mit Kamera wechseln Kamera und Antwort per Klick aufs kleine Feld (je Spieler gemerkt)
let cardSwap = {};

function answerSide(p) {
    if (S.phase === 'ask') return liveUsed[p.id] ? copyCanvas(liveCanvas(p.id)) : null;
    return p.answer ? answerNode(p.answer) : null;
}

function drawPlayers() {
    const box = $('players');
    box.innerHTML = '';
    for (const p of S.players) {
        const card = el('div', 'pl' + (p.isMe ? ' me' : '') + (p.out ? ' out' : '') +
            (p.correct === true ? ' ok' : p.correct === false ? ' bad' : ''));
        card.style.setProperty('--c', PLAYER_COLORS[S.players.indexOf(p) % PLAYER_COLORS.length]);
        const vid = videoFor(p.id, mediaFor(p.id).track, p.isMe);
        const ans = isHost && !p.isMe && vid ? answerSide(p) : null;
        const swapped = !!ans;
        let camEl = null;
        if (vid) {
            const cam = el('div', 'pcam16');
            cam.append(vid);
            camEl = cam;
            // Host: Klick auf eine Kamera zeigt sie groß an
            if (isHost) {
                cam.style.cursor = 'zoom-in';
                cam.addEventListener('click', () => openZoom(p.id, p.name));
            }
            if (ans) {
                const sw = !!cardSwap[p.id];
                const main = el('div', 'swapMain');
                const small = el('div', 'swapBox');
                small.title = sw ? 'Zur Kamera wechseln' : 'Zur Antwort wechseln';
                if (sw) { main.append(ans); small.append(cam); }
                else { main.append(cam); small.append(ans); }
                small.addEventListener('click', (e) => { e.stopPropagation(); cardSwap[p.id] = !sw; drawPlayers(); });
                card.append(main, small);
            } else {
                card.append(cam);
            }
        } else {
            const img = el('img', 'av');
            img.src = p.avatar;
            img.alt = '';
            card.append(img);
        }
        const tag = el('div', 'nametag', (p.premium ? '💎 ' : '') + p.name);
        if (p.schild) {
            tag.textContent = '';
            const im = el('img', 'schild-img');
            im.src = p.schild;
            im.alt = p.name;
            tag.append(im);
        }
        card.append(tag);

        if (S.sechsModus !== 'zaehlen') {
            const dots = el('div', 'dots');
            for (let i = 0; i < 3; i++) dots.append(el('span', i < p.lives ? 'on' : ''));
            card.append(dots);
        }

        const showSubs = S.phase === 'over' || S.mode === 'rapid';
        if (camEl) {
            // Auf der Cam statt Text: Symbole mit Zahlen
            camEl.append(el('div', 'badges', `🎲 ${p.sixes}  🃏 ${p.joker}` + (showSubs ? `  🪙 ${p.points}` : '')));
        } else {
            card.append(el('div', 'sm', `Sechsen: ${p.sixes} · Joker: ${p.joker}`));
            if (showSubs) card.append(el('div', 'sm', `Subs: ${p.points}`));
        }

        if (S.phase === 'ask') {
            card.append(el('div', 'sm', p.answered ? 'hat geantwortet' : 'denkt nach …'));
        }
        if (!swapped) {
            if (p.spyingOn && p.spyingOn.length) card.append(el('div', 'sm spyTag', '👀 schaut bei ' + p.spyingOn.join(', ')));
        if (S.phase === 'ask' && !p.isMe && (isHost || p.spiedByMe)) { if (liveUsed[p.id]) card.append(liveCanvas(p.id)); }
            else if (p.answer && !(S.camReveal && vid && ['reveal', 'result'].includes(S.phase))) card.append(answerNode(p.answer));
        }

        if (isHost && S.phase === 'reveal' && p.answered && !p.out) {
            card.append(el('div', 'sm mark', marks[p.id] ? '✓ richtig markiert' : '✗ falsch markiert'));
        }
        const showCam = !!vid && !!S.camReveal && ['reveal', 'result'].includes(S.phase);
        if (!swapped) {
            if (['reveal', 'result'].includes(S.phase) && (p.answer || showCam)) card.classList.add('reveal');
            if (showCam) card.classList.add('camrev');
        }
        box.append(card);
    }
}

// ---------- Zeichenfeld (Antwort wird gemalt) ----------
let pad = null, padCtx = null, padKey = null, padColor = '#111111', padDown = false, padLast = null, padBtn = null, padInfo = null;

function initPad() {
    pad = el('canvas', 'pad');
    pad.width = 800;
    pad.height = 500;
    padCtx = pad.getContext('2d');
    const pos = (e) => {
        const r = pad.getBoundingClientRect();
        return { x: (e.clientX - r.left) * pad.width / r.width, y: (e.clientY - r.top) * pad.height / r.height };
    };
    pad.addEventListener('pointerdown', (e) => { padDown = true; padLast = pos(e); pad.setPointerCapture(e.pointerId); });
    pad.addEventListener('pointermove', (e) => {
        if (!padDown) return;
        const p = pos(e);
        padCtx.strokeStyle = padColor;
        padCtx.lineWidth = 8;
        padCtx.lineCap = 'round';
        padCtx.beginPath();
        padCtx.moveTo(padLast.x, padLast.y);
        padCtx.lineTo(p.x, p.y);
        padCtx.stroke();
        queueSeg([r3(padLast.x / pad.width), r3(padLast.y / pad.height), r3(p.x / pad.width), r3(p.y / pad.height), padColor]);
        padLast = p;
    });
    const up = () => { padDown = false; };
    pad.addEventListener('pointerup', up);
    pad.addEventListener('pointercancel', up);

    const bar = el('div', 'row');
    for (const col of ['#111111', '#d62828', '#1d4ed8', '#15803d']) {
        const s = el('button', 'swatch');
        s.type = 'button';
        s.style.background = col;
        s.onclick = () => { padColor = col; };
        bar.append(s);
    }
    bar.append(btn('Löschen', 'red', () => { clearPad(); queueClear(); }));
    padBtn = btn('Abschicken', 'green', () => api('answer', { answer: pad.toDataURL('image/jpeg', 0.6) }));
    padInfo = el('div', 'sm', '');
    const col = el('div', 'padCol');
    col.append(el('div', 'sm', 'Male deine Antwort:'), bar, pad, padBtn, padInfo);
    const spyPanel = el('div', 'spyPanel');
    spyPanel.id = 'spyPanel';
    const row = el('div', 'padRow');
    row.append(col, spyPanel);
    $('padBox').append(row);
    clearPad();
}

function clearPad() {
    padCtx.fillStyle = '#ffffff';
    padCtx.fillRect(0, 0, pad.width, pad.height);
}

// Abgeschaute Zeichnungen neben dem eigenen Zeichenfeld (nur für den Spicker)
function drawSpyPanel() {
    const panel = $('spyPanel');
    if (!panel) return;
    panel.innerHTML = '';
    for (const p of S.players.filter(x => x.spiedByMe)) {
        const shot = el('div', 'spyShot');
        shot.append(el('div', 'sm', `👀 ${p.name}`));
        if (liveUsed[p.id]) shot.append(copyCanvas(liveCanvas(p.id)));
        else shot.append(el('div', 'sm', 'noch nichts gemalt'));
        panel.append(shot);
    }
}

function updatePad() {
    const box = $('padBox');
    const me = S.me;
    const show = !isHost && S.phase === 'ask' && me && !me.out;
    drawSpyPanel();
    box.style.display = show ? 'block' : 'none';
    if (!show) return;
    const key = S.round + '|' + S.mode;
    if (padKey !== key) { padKey = key; clearPad(); }
    padBtn.textContent = me.answered ? 'Zeichnung ändern' : 'Abschicken';
    padInfo.textContent = me.answered ? 'Deine Zeichnung ist gespeichert.' : '';
}

// Antwort anzeigen: Zeichnung als Bild, sonst Text
function answerNode(a, cls = 'ans') {
    if (a && a.startsWith('data:image')) {
        const im = el('img', 'ans-img');
        im.src = a;
        im.alt = 'Zeichnung';
        return im;
    }
    return el('div', cls, a);
}

// ---------- Live-Striche ----------
let drawQueue = [], flushing = false, lastStroke = 0, viewKey = null, strokeRoundKey = null;
const liveCvs = {};
const liveUsed = {};
const r3 = (v) => Math.round(v * 1000) / 1000;

function queueSeg(seg) {
    const last = drawQueue[drawQueue.length - 1];
    if (Array.isArray(last)) last.push(seg); else drawQueue.push([seg]);
}
function queueClear() { drawQueue.push('clear'); }

async function flushDraw() {
    if (flushing || !drawQueue.length) return;
    if (!S || S.phase !== 'ask') { drawQueue = []; return; }
    flushing = true;
    try {
        while (drawQueue.length) {
            const op = drawQueue.shift();
            await fetch('ei_api.php', {
                method: 'POST',
                body: new URLSearchParams({ code, action: 'draw', data: op === 'clear' ? 'clear' : JSON.stringify(op) }),
                cache: 'no-store',
            });
        }
    } finally { flushing = false; }
}
setInterval(flushDraw, 200);

function liveCanvas(pid) {
    if (!liveCvs[pid]) {
        const cv = el('canvas', 'live-cv');
        cv.width = 400;
        cv.height = 250;
        const cx = cv.getContext('2d');
        cx.fillStyle = '#ffffff';
        cx.fillRect(0, 0, cv.width, cv.height);
        liveCvs[pid] = cv;
    }
    return liveCvs[pid];
}

function clearLive(pid) {
    liveUsed[pid] = false;
    const cv = liveCvs[pid];
    if (!cv) return;
    const cx = cv.getContext('2d');
    cx.fillStyle = '#ffffff';
    cx.fillRect(0, 0, cv.width, cv.height);
}

function applyStrokes(list) {
    for (const st of list) {
        if (st.d === myId) continue;   // eigene Striche sind schon lokal sichtbar
        if (st.s === null) { clearLive(st.d); continue; }
        if (st.s.length) liveUsed[st.d] = true;
        const cv = liveCanvas(st.d);
        const cx = cv.getContext('2d');
        cx.lineWidth = 3;
        cx.lineCap = 'round';
        for (const [x0, y0, x1, y1, col] of st.s) {
            cx.strokeStyle = col;
            cx.beginPath();
            cx.moveTo(x0 * cv.width, y0 * cv.height);
            cx.lineTo(x1 * cv.width, y1 * cv.height);
            cx.stroke();
        }
    }
}

// Wer sieht wessen Striche: Host alle anderen, Spicker nur die Spieler, bei denen er schaut
function syncStrokes() {
    const viewers = S.players.filter(p => !p.isMe && (isHost || p.spiedByMe)).map(p => p.id).sort().join(',');
    const roundKey = S.round + '|' + S.mode + '|' + S.phase;
    if (viewers !== viewKey || roundKey !== strokeRoundKey) {
        // Sichtbarkeit oder Runde hat sich geändert: alles neu einlesen
        viewKey = viewers;
        strokeRoundKey = roundKey;
        lastStroke = 0;
        for (const pid in liveCvs) clearLive(pid);
        return;
    }
    const list = S.strokes || [];
    applyStrokes(list);
    if (list.length) lastStroke = list[list.length - 1].id;
}

// ---------- Kamera und Mikrofon (LiveKit, gleicher Raum wie das Brett) ----------
const LK = window.LivekitClient;
const IS_MOBILE = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
const arena = $('arena');
const camBtn = $('camBtn');
const micBtn = $('micBtn');
let room = null;
let roomPlayers = [];
let lastCamSig = '';
let speakingSet = new Set();
const audioEls = new Map();
const videoCache = new Map();

function setStatus(text) { $('lkStatus').textContent = text; }

function rememberFlag(name, on) {
    if (name === 'kr_cam' && window.KRMediaPreferences) {
        window.KRMediaPreferences.set(name, on);
        return;
    }
    try { if (on) sessionStorage.setItem(name, '1'); else sessionStorage.removeItem(name); } catch (e) {}
}
function wasFlagOn(name) {
    if (name === 'kr_cam' && window.KRMediaPreferences && window.KRMediaPreferences.get(name)) return true;
    try { return sessionStorage.getItem(name) === '1'; } catch (e) { return false; }
}

function participantFor(id) {
    if (!room) return null;
    if (id === myId) return room.localParticipant;
    return room.remoteParticipants.get(id) || null;
}

function mediaFor(id) {
    const p = participantFor(id);
    if (!p) return { track: null, micOn: false };
    const pub = p.getTrackPublication(LK.Track.Source.Camera);
    const track = pub && pub.track && !pub.isMuted ? pub.track : null;
    return { track, micOn: !!p.isMicrophoneEnabled };
}

function dropVideo(id) {
    const c = videoCache.get(id);
    if (!c) return;
    c.track.detach(c.el);
    videoCache.delete(id);
}

function videoFor(id, track, mirror) {
    if (!track) { dropVideo(id); return null; }
    const c = videoCache.get(id);
    if (c && c.sid === track.sid) {
        c.el.style.transform = mirror ? 'scaleX(-1)' : '';
        return c.el;
    }
    dropVideo(id);
    const v = track.attach();
    v.playsInline = true;
    v.muted = true;
    v.style.transform = mirror ? 'scaleX(-1)' : '';
    v.addEventListener('loadedmetadata', () => v.classList.toggle('portrait', v.videoHeight > v.videoWidth));
    videoCache.set(id, { sid: track.sid, el: v, track });
    return v;
}

function buildCam(p) {
    const m = mediaFor(p.discord_id);
    const isMe = p.discord_id === myId;
    const card = el('div', 'pcard' + (speakingSet.has(p.discord_id) ? ' speaking' : ''));
    const cam = el('div', 'pcam');
    const video = videoFor(p.discord_id, m.track, isMe);
    if (video) {
        cam.append(video);
    } else {
        const img = el('img', 'pph');
        img.src = p.avatar_url;
        img.alt = '';
        cam.append(img);
    }
    card.append(cam);
    if (m.micOn) card.append(el('div', 'pmic', '🎤'));
    card.append(el('div', 'pstate ' + (video ? 'on' : 'off')));
    card.append(el('div', 'pname', (p.is_host ? '👑 ' : '') + (p.premium ? '💎 ' : '') + p.username));
    return card;
}

function syncCamButtons() {
    const lp = room ? room.localParticipant : null;
    const camOn = !!(lp && lp.isCameraEnabled);
    const micOn = !!(lp && lp.isMicrophoneEnabled);
    camBtn.textContent = camOn ? 'Kamera aus' : 'Kamera an';
    camBtn.classList.toggle('active', camOn);
    micBtn.textContent = micOn ? '🎤 Stumm schalten' : 'Mikrofon an';
    micBtn.classList.toggle('active', micOn);
}

function drawCams() {
    syncCamButtons();
    // Kamera-Videos sitzen in den Spielerkarten und der Lehrkraft-Kachel, deshalb dort neu zeichnen
    if (S) { drawHostTile(); drawPlayers(); }
    arena.innerHTML = '';
    return;
    const sig = JSON.stringify(roomPlayers.map(p => {
        const m = mediaFor(p.discord_id);
        return [p.discord_id, p.username, p.avatar_url, p.is_host, p.premium, m.track ? m.track.sid : '', m.micOn, speakingSet.has(p.discord_id)];
    }));
    if (sig === lastCamSig) return;
    lastCamSig = sig;
    for (const id of [...videoCache.keys()]) {
        if (!mediaFor(id).track) dropVideo(id);
    }
    arena.innerHTML = '';
    const order = [...roomPlayers.filter(p => p.is_host), ...roomPlayers.filter(p => !p.is_host)];
    for (const p of order) arena.append(buildCam(p));
}

async function refreshRoomPlayers() {
    try {
        const res = await fetch('/api/players.php?code=' + encodeURIComponent(code), { cache: 'no-store' });
        if (res.ok) roomPlayers = await res.json();
    } catch (e) {}
    // Nur die Knöpfe aktualisieren, die Karten nicht alle 2 Sekunden neu zeichnen
    syncCamButtons();
    setTimeout(refreshRoomPlayers, 2000);
}

async function restoreMedia() {
    if (wasFlagOn('kr_cam')) {
        try { await room.localParticipant.setCameraEnabled(true); }
        catch (e) { setStatus('Kamera konnte nicht gestartet werden: ' + e.message); }
    }
    if (wasFlagOn('kr_mic')) {
        try { await room.localParticipant.setMicrophoneEnabled(true); }
        catch (e) { setStatus('Mikrofon konnte nicht gestartet werden: ' + e.message); }
    }
}

async function connectLiveKit() {
    if (!LK) { setStatus('LiveKit konnte nicht geladen werden. Internetverbindung prüfen.'); return; }
    if (room) { room.disconnect(); room = null; }
    setStatus('verbinde …');
    try {
        const res = await fetch('/api/livekit_token.php?code=' + encodeURIComponent(code), { cache: 'no-store' });
        const data = await res.json();
        if (!res.ok || !data.token) throw new Error(data.error || 'kein Zugang');

        room = new LK.Room({
            adaptiveStream: true,
            dynacast: true,
            videoCaptureDefaults: {
                resolution: IS_MOBILE ? { width: 320, height: 180, frameRate: 15 } : { width: 640, height: 360, frameRate: 20 },
            },
        });
        const E = LK.RoomEvent;
        for (const ev of [E.ParticipantConnected, E.ParticipantDisconnected, E.TrackMuted, E.TrackUnmuted, E.LocalTrackPublished, E.LocalTrackUnpublished]) {
            room.on(ev, () => drawCams());
        }
        room.on(E.TrackSubscribed, (track, pub, participant) => {
            if (track.kind === 'audio') {
                const a = track.attach();
                a.style.display = 'none';
                document.body.append(a);
                audioEls.set(participant.identity, a);
            }
            drawCams();
        });
        room.on(E.TrackUnsubscribed, (track, pub, participant) => {
            if (track.kind === 'audio') audioEls.delete(participant.identity);
            track.detach().forEach(a => a.remove());
            drawCams();
        });
        room.on(E.ActiveSpeakersChanged, (sp) => {
            speakingSet = new Set(sp.map(s => s.identity));
            drawCams();
        });
        room.on(E.Reconnecting, () => setStatus('Verbindung wird wiederhergestellt …'));
        room.on(E.Reconnected, () => { setStatus(''); drawCams(); });
        room.on(E.Disconnected, () => {
            window.KRHostAudioRoom = null;
            if (window.KRHostAudioShare) window.KRHostAudioShare.setRoom(null);
            setStatus('getrennt, bitte Seite neu laden');
        });

        await room.connect(data.url, data.token);
        window.KRHostAudioRoom = room;
        if (window.KRHostAudioShare) window.KRHostAudioShare.setRoom(room);
        setStatus('');
        await restoreMedia();
        drawCams();
    } catch (e) {
        setStatus('Verbindung fehlgeschlagen: ' + e.message);
        setTimeout(connectLiveKit, 6000);
    }
}

camBtn.addEventListener('click', async () => {
    if (!room) return;
    try {
        const on = room.localParticipant.isCameraEnabled;
        await room.localParticipant.setCameraEnabled(!on);
        rememberFlag('kr_cam', !on);
    } catch (e) {
        alert('Kamera konnte nicht gestartet werden: ' + e.message);
    }
    drawCams();
});

micBtn.addEventListener('click', async () => {
    if (!room) return;
    try {
        const on = room.localParticipant.isMicrophoneEnabled;
        await room.localParticipant.setMicrophoneEnabled(!on);
        rememberFlag('kr_mic', !on);
    } catch (e) {
        alert('Mikrofon konnte nicht gestartet werden: ' + e.message);
    }
    drawCams();
});

document.addEventListener('click', () => { if (room) room.startAudio().catch(() => {}); });

let AC = null;
function audio() {
    if (!AC) { const C = window.AudioContext || window.webkitAudioContext; if (!C) return null; AC = new C(); }
    if (AC.state === 'suspended') AC.resume().catch(() => {});
    return AC;
}
['click', 'keydown'].forEach(ev => document.addEventListener(ev, audio, { passive: true }));

function tone(freq, dur = 0.2, type = 'sine', delay = 0, vol = 0.2) {
    const c = audio(); if (!c) return;
    const t = c.currentTime + delay;
    const o = c.createOscillator(), g = c.createGain();
    o.type = type; o.frequency.setValueAtTime(freq, t);
    g.gain.setValueAtTime(vol, t); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
    o.connect(g); g.connect(c.destination); o.start(t); o.stop(t + dur + 0.02);
}
const sfx = {
    bell:    () => { tone(988, 0.9, 'sine', 0, 0.25); tone(988, 0.9, 'sine', 0.9, 0.2); },
    fanfare: () => { [523, 659, 784, 1047].forEach((f, i) => tone(f, 0.25, 'triangle', i * 0.15, 0.22)); },
    wrong:   () => { tone(330, 0.25, 'sawtooth', 0, 0.2); tone(220, 0.4, 'sawtooth', 0.22, 0.2); },
    right:   () => { tone(660, 0.12, 'triangle'); tone(880, 0.2, 'triangle', 0.12); },
    fail:    () => { [392, 349, 330, 262].forEach((f, i) => tone(f, 0.45, 'triangle', i * 0.4, 0.22)); },
};

const LEHRER = [
    'Setzen!', 'Das war ja mal gar nichts.', 'Ich bin enttäuscht.', 'Handy weg, sonst gibt es Strafarbeit!',
    'Abschreiben zählt nicht als Wissen.', 'Wer hat denn da gespickt?', 'Das wird noch Thema bei den Eltern.',
    'Ruhe! Hier wird gelernt!', 'Gut. Das hätte ich nicht erwartet.',
];

let fx0 = { phase: null, cls: null, out: false, lives: null };
let autoRev = false;

function say(text) {
    const t = document.getElementById('teacher');
    if (t) t.textContent = '🧑‍🏫 Lehrer: „' + text + '“';
}

function failOverlay() {
    const f = document.getElementById('fail');
    f.style.display = 'flex';
    sfx.fail();
    setTimeout(() => { f.style.display = 'none'; }, 4500);
}

function fx() {
    if (!S) return;
    if (fx0.phase !== S.phase) {
        if (S.phase === 'ask') { sfx.bell(); say('Setzen! Die Zeit läuft.'); }
        if (S.phase === 'reveal') say(LEHRER[Math.floor(Math.random() * LEHRER.length)]);
        if (S.phase === 'result' && S.me && fx0.lives !== null && S.me.lives < fx0.lives) sfx.wrong();
        if (S.phase === 'result' && S.me && fx0.lives !== null && S.me.lives === fx0.lives && S.me.answered && !S.me.out) sfx.right();
        fx0.phase = S.phase;
    }
    if (S.class && fx0.cls !== null && S.class !== fx0.cls) { sfx.fanfare(); say('Klasse ' + S.class + '! Ein neues Schuljahr beginnt.'); }
    if (S.class) fx0.cls = S.class;
    if (S.me) {
        if (S.me.out && !fx0.out) failOverlay();
        fx0.out = S.me.out;
        fx0.lives = S.me.lives;
    }
}

// Hintergrund: Flugzeuge plus Schul-Formeln und Begriffe (blass, wandern langsam durchs Bild)
const HINTERGRUND = [
    'E = mc²', 'a² + b² = c²', 'F = m · a', 'v = s / t', 'U = R · I', 'A = π · r²', 'sin²α + cos²α = 1',
    'x = (−b ± √(b²−4ac)) / 2a', 'y = mx + b', '∫ x dx = x²/2', 'π ≈ 3,14', '½ + ⅓ = ⅚',
    'H₂O', 'CO₂', 'NaCl', 'C₆H₁₂O₆', '6CO₂ + 6H₂O → C₆H₁₂O₆ + 6O₂', 'pH = −log[H⁺]',
    'Der · Die · Das', 'I am · you are · he is', 'Hello · Good morning', 'Shakespeare · Goethe · Kant',
    '1789 · 1914 · 1945 · 1989', 'Grundgesetz 1949', 'Gewaltenteilung', 'Angebot & Nachfrage',
    'Amazonas · Nil · Donau', 'Everest 8848 m', 'Paris · Rom · Berlin', 'Erde → Sonne: 150 Mio. km',
    'Mitochondrien', 'Photosynthese', 'Lichtgeschwindigkeit c', 'Pythagoras', 'Kopfrechnen 7 × 8 = 56'
];

(function planes() {
    const box = document.querySelector('.planes');
    for (let i = 0; i < 16; i++) {
        const s = document.createElement('span');
        const istFlieger = Math.random() < 0.35;
        s.textContent = istFlieger ? '✈' : HINTERGRUND[Math.floor(Math.random() * HINTERGRUND.length)];
        s.style.top = (Math.random() * 90) + 'vh';
        s.style.fontSize = istFlieger ? (18 + Math.random() * 26) + 'px' : (14 + Math.random() * 14) + 'px';
        s.style.whiteSpace = 'nowrap';
        s.style.animationDuration = (18 + Math.random() * 16) + 's';
        s.style.animationDelay = (-Math.random() * 30) + 's';
        box.append(s);
    }
})();

initPad();
load();
refreshRoomPlayers();
connectLiveKit();
</script>
<script>
// Alle Spieler im Raum folgen dem Moduswechsel des Hosts
(function () {
    const CUR = 'eingestuhlt';
    const PAGES = { points: '/modes/board/board.php', hearts: '/modes/herzen/herzen.php', last_man_standing: '/modes/last_man_standing/lms.php', dumm_drauf: '/modes/dumm_drauf/dumm_drauf.php', eingestuhlt: '/modes/eingestuhlt/eingestuhlt.php', werwolf: '/modes/werwolf/werwolf.php', stadt_land_fluss: '/modes/stadt_land_fluss/slf.php', montagsmaler: '/modes/montagsmaler/mm.php', wuerde_eher: '/modes/wuerde_eher/wuerde_eher.php', zwei_wahrheiten: '/modes/zwei_wahrheiten/zwl.php', kategorien_bombe: '/modes/kategorien_bombe/kb.php', imposter: '/modes/imposter/imp.php', stadt_land_luege: '/modes/stadt_land_luege/slg.php', schaetz_imposter: '/modes/schaetz_imposter/sch.php', meinungs_imposter: '/modes/meinungs_imposter/mei.php', emoji_erklaerer: '/modes/emoji_erklaerer/emo.php', stille_post: '/modes/stille_post/sp.php', speed_kopie: '/modes/speed_kopie/sk.php', aktivitaet: '/modes/aktivitaet/raum.php', higher_lower: '/modes/higher_lower/raum.php' };
    const code = new URLSearchParams(location.search).get('code') || '';
    const hostDisplay = new URLSearchParams(location.search).get('host_display') === '1';
    const hostControlFrame = new URLSearchParams(location.search).get('host_control_frame') === '1';
    async function checkMode() {
        try {
            const res = await fetch('/api/room_mode.php?code=' + encodeURIComponent(code), { cache: 'no-store' });
            if (res.ok) {
                const j = await res.json();
                if (j.mode && j.mode !== CUR && PAGES[j.mode]) {
                    location.href = PAGES[j.mode] + '?code=' + encodeURIComponent(code) + (hostDisplay ? '&host_display=1' : '') + (hostControlFrame ? '&host_control_frame=1' : '');
                    return;
                }
            }
        } catch (e) {}
        setTimeout(checkMode, 2000);
    }
    checkMode();
})();
</script>
<script>(function(){try{var c=new URLSearchParams(location.search).get('code');if(c)localStorage.setItem('kr_last_room',JSON.stringify({code:c.toUpperCase(),t:Date.now()}));}catch(e){}})();</script>
<script src="/js/bigtext.js"></script>
<?php require_once dirname(__DIR__) . '/mode_redirect.php'; echo mode_redirect_script('eingestuhlt'); ?>
</body>
</html>
<!-- Version 1.50 -->