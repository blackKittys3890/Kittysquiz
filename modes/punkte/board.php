<?php
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// Version 8.44
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once __DIR__ . '/teams.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

$code = strtoupper($_GET['code'] ?? $_POST['code'] ?? '');
$stmt = db()->prepare('SELECT id, code, host_id, mode, guest_token FROM kr_rooms WHERE code = ?');
$stmt->execute([$code]);
$room = $stmt->fetch();
if (!$room) die('Raum nicht gefunden. <a href="/lobby.php">Zurück</a>');
$roomId = (int)$room['id'];
$isHost = $room['host_id'] === $user['id'];
$isGuest = !empty($user['guest']);
// Gast-Link mit Geheimschlüssel: nur dieser Link lässt Gäste ins Board
$gastLink = !empty($room['guest_token'])
    ? 'https://kittysquiz.app/gast.php?code=' . urlencode((string)$room['code']) . '&t=' . urlencode((string)$room['guest_token'])
    : '';
$currentMode = $room['mode'] ?? 'points';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = $_POST['switch_mode'];
    if ($isHost && in_array($newMode, ['points', 'hearts', 'eingestuhlt', 'dumm_drauf', 'schnellmodus'], true) && mode_selectable($newMode)) {
        db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?')->execute([$newMode, $code]);
        if ($newMode === 'schnellmodus') { db()->prepare('UPDATE kr_rooms SET board_round = 1 WHERE code = ?')->execute([$code]); }
        if ($newMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . $code); exit; }
        elseif ($newMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . $code); exit; }
        elseif ($newMode === 'dumm_drauf') { header('Location: /modes/hau_drauf/dumm_drauf.php?code=' . $code); exit; }
        else { header('Location: /modes/punkte/board.php?code=' . $code); exit; }
    }
}

if ($currentMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . urlencode($code)); exit; }
elseif ($currentMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . urlencode($code)); exit; }
elseif ($currentMode === 'dumm_drauf') { header('Location: /modes/hau_drauf/dumm_drauf.php?code=' . urlencode($code)); exit; }

ensureTeams($roomId);

db()->prepare('
    INSERT INTO kr_room_players (room_id, discord_id, username, avatar, premium, decoration, team_id, last_seen)
    VALUES (?, ?, ?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), premium = VALUES(premium), decoration = VALUES(decoration), last_seen = NOW()
')->execute([
    $roomId, $user['id'], $user['name'] ?? $user['username'], $user['avatar'],
    $user['premium'] ?? 0, $user['decoration'] ?? null
]);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Spielfeld <?= htmlspecialchars($code) ?> – <?= APP_NAME ?></title>
    <style>
        body { font-family: system-ui, sans-serif; background: #1f1438; color: #f5f0ff; margin: 0; padding: 30px; }
        a { color: #7fe7d9; }
        h1 { margin: 14px 0 0; }
        .muted { opacity: .6; font-size: 14px; }

        .topbar { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        .btn {
            padding: 10px 16px; border: none; border-radius: 10px;
            background: #7b2ff7; color: #fff; font-weight: bold; cursor: pointer; text-decoration: none; display: inline-block;
        }
        .btn:hover:not(:disabled) { filter: brightness(1.1); }
        .btn:disabled { opacity: .4; cursor: default; }
        .btn.danger { background: #ff3b5c; }
        .btn.grey { background: #444; }
        .btn.camBtn { background: #3ddbc4; color: #1f1438; }
        .btn.camBtn.active { background: #ff3ea5; color: #fff; }
        .btn.hostBtn { background: #f5b400; color: #1f1438; }
        .btn.block { display: block; width: 100%; margin-top: 8px; box-sizing: border-box; }
        .btn.small { padding: 6px 10px; font-size: 13px; }
        .btn.buzz { background: #ff3ea5; font-size: 22px; padding: 18px 40px; min-width: 260px; }
        .btn.sel { outline: 3px solid #fff; }
        select.btn { background: #3b2a6b; }
        .buzzInfo { font-size: 22px; font-weight: bold; color: #f5d000; width: 100%; text-align: center; }

        .turnBar { display: none; margin-top: 14px; padding: 10px 16px; border-radius: 12px; font-weight: bold; color: #fff; text-align: center; text-shadow: 0 1px 3px rgba(0,0,0,.5); }
        .boardInfo { margin-top: 14px; font-size: 16px; opacity: .85; text-align: center; }
        .boardInfo b { color: #f5d000; }

        .boardWrap { width: 100%; margin-top: 10px; }
        .board { display: grid; grid-template-columns: repeat(6, 1fr); gap: 10px; }
        .head { background: linear-gradient(180deg, #ff3b5c, #b0123a); border-radius: 12px; padding: 14px 8px; text-align: center; font-weight: bold; min-height: 52px; display: flex; align-items: center; justify-content: center; }
        .head.clickable { cursor: pointer; }
        .head.clickable:hover { filter: brightness(1.15); }

        .pts { background: #2c1d52; border-radius: 10px; padding: 16px 8px; text-align: center; font-style: italic; font-weight: bold; color: #c9b8ff; min-height: 56px; display: flex; align-items: center; justify-content: center; cursor: pointer; }
        .pts.clickable:hover { filter: brightness(1.2); }
        .pts.open { outline: 3px solid #3ddbc4; }
        .pts.played { background: #120b22; color: #3ddbc4; font-style: normal; font-size: 22px; cursor: default; }
        .pts.error-missing { background: #7a1f2c !important; color: #fff; font-style: normal; font-size: 13px; }

        .camBar { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-top: 22px; }
        .lkStatus { font-size: 14px; opacity: .8; }

        .arena { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 8px; margin-top: 16px; }
        .pcard { position: relative; aspect-ratio: 16 / 9; border-radius: 14px; overflow: hidden; border: 3px solid #666; background: #1a1030; cursor: pointer; }
        .pcam { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; background: radial-gradient(circle at top, #3b2a6b, #120b22); }
        .pcam video { width: 100%; height: 100%; object-fit: cover; }
        .pph { width: 42%; aspect-ratio: 1; border-radius: 50%; opacity: .9; }

        .pscore { position: absolute; top: 8px; left: 8px; z-index: 2; padding: 3px 10px; border-radius: 12px; font-weight: bold; font-size: 13px; color: #fff; text-shadow: 0 1px 2px rgba(0,0,0,.5); }
        .pscoreHost { background: #f5b400; color: #1f1438; text-shadow: none; }
        .pmic { position: absolute; top: 8px; right: 8px; z-index: 2; width: 28px; height: 28px; border-radius: 50%; background: rgba(0,0,0,.45); display: flex; align-items: center; justify-content: center; font-size: 15px; }
        .pstate { position: absolute; bottom: 14px; left: 8px; z-index: 2; width: 14px; height: 14px; border-radius: 50%; }
        .pstate.on { background: #38d26b; box-shadow: 0 0 6px #38d26b; }
        .pstate.off { background: #f5a623; color: #1f1438; font-size: 10px; line-height: 14px; text-align: center; font-weight: bold; }

        .pname { position: absolute; bottom: 8px; left: 50%; transform: translateX(-50%); z-index: 2; display: flex; align-items: center; gap: 6px; padding: 3px 12px 3px 3px; border-radius: 20px; color: #fff; font-weight: bold; font-size: 13px; max-width: 90%; box-sizing: border-box; }
        .pavwrap { position: relative; width: 22px; height: 22px; flex-shrink: 0; }
        .pav { width: 22px; height: 22px; border-radius: 50%; background: #1a1030; display: block; border: 1px solid rgba(255,255,255,.6); box-sizing: border-box; }
        .pdeco { position: absolute; left: -17%; top: -17%; width: 134%; height: 134%; pointer-events: none; }
        .pnametext { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }

        .zoom { position: fixed; inset: 0; background: rgba(0,0,0,.85); display: none; flex-direction: column; align-items: center; justify-content: center; gap: 16px; padding: 20px; z-index: 50; box-sizing: border-box; }
        .zoomBox { width: min(92vw, 960px); }
        .zoomBox .pcard { width: 100%; cursor: default; }
        .zoomBox .pph { width: 30%; }
        .zoomBox .pname { font-size: 18px; }
        .zoomBox .pav { width: 36px; height: 36px; }
        .zoomBox .pavwrap { width: 36px; height: 36px; }

        .modal { position: fixed; inset: 0; background: rgba(0,0,0,.6); display: none; align-items: center; justify-content: center; padding: 20px; z-index: 40; }
        .modal .box { background: #2c1d52; border-radius: 16px; padding: 24px; width: min(480px, 100%); max-height: 85vh; overflow: auto; box-sizing: border-box; }
        .modal h3 { margin-top: 0; }
        .modal .section { margin-top: 20px; }
        .prow { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,.1); }
        .swatch { width: 18px; height: 18px; border-radius: 50%; display: inline-block; margin-right: 8px; flex-shrink: 0; }
        .tsel { padding: 6px 8px; border-radius: 8px; border: none; background: #3b2a6b; color: #fff; }
        .addTeam { display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap; align-items: center; }
        .addTeam input[type=text] { flex: 1; min-width: 140px; padding: 10px; border: none; border-radius: 10px; }
        .addTeam input[type=color] { width: 52px; height: 42px; border: none; background: none; padding: 0; }
        .row { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; align-items: center; }

        .question { position: fixed; inset: 0; background: rgba(10,5,25,.75); pointer-events: none; display: none; align-items: center; justify-content: center; padding: 30px; z-index: 30; }
        .qbox { pointer-events: auto; background: linear-gradient(160deg, #2c1d52, #1a1030); border: 3px solid #3ddbc4; border-radius: 20px; padding: 36px; width: min(900px, 100%); text-align: center; box-sizing: border-box; }
        .qCategory { font-size: 18px; opacity: .85; margin-bottom: 14px; }
        .qText { font-size: 32px; font-weight: bold; white-space: pre-wrap; line-height: 1.3; }

        .qImage { display: block; margin: 16px auto; max-width: 100%; max-height: 300px; border-radius: 12px; object-fit: contain; cursor: zoom-in; transition: transform 0.2s; }
        .qImage:hover { transform: scale(1.02); }

        .qPreview { margin-top: 16px; font-size: 14px; opacity: .7; }
        .qAnswer { margin-top: 24px; padding: 14px; border-radius: 12px; background: rgba(255,210,0,.15); border: 2px dashed #f5b400; font-size: 20px; white-space: pre-wrap; }
        .qWait { margin-top: 24px; opacity: .7; font-size: 18px; }
        .qButtons { display: flex; gap: 12px; flex-wrap: wrap; justify-content: center; margin-top: 28px; }
        .qButtons .btn { min-width: 170px; }
        .resolve { width: 100%; display: flex; flex-direction: column; gap: 8px; align-items: center; }
        .rlabel { font-weight: bold; opacity: .85; margin-top: 6px; }

        .image-zoom { position: fixed; inset: 0; background: rgba(0,0,0,.95); display: none; align-items: center; justify-content: center; z-index: 100; cursor: zoom-out; padding: 20px; box-sizing: border-box; }
        .image-zoom img { max-width: 100%; max-height: 100%; border-radius: 8px; object-fit: contain; box-shadow: 0 0 40px rgba(255,255,255,0.1); }

        @media (max-width: 700px) {
            body { padding: 14px; }
            h1 { font-size: 20px; }
            .topbar { gap: 10px; margin-top: 50px; }
            .boardWrap { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px -14px 0; padding: 0 14px 8px; }
            .board { grid-template-columns: repeat(6, minmax(120px, 1fr)); gap: 6px; min-width: 760px; }
            .head { font-size: 13px; padding: 10px 6px; min-height: 44px; }
            .pts { font-size: 16px; min-height: 44px; padding: 10px 4px; }
            .pts.played { font-size: 18px; }
            .camBar { gap: 8px; }
            .camBar .btn { flex: 1 1 auto; padding: 10px 12px; font-size: 14px; }
            .arena { grid-template-columns: repeat(2, 1fr); gap: 6px; }
            .pname { font-size: 11px; }
            .modal .box { padding: 16px; }
            .qbox { padding: 20px; }
            .qText { font-size: 22px; }
            .qAnswer { font-size: 16px; }
            .qButtons .btn { min-width: 0; flex: 1 1 45%; }
        }
        .pcard.speaking { box-shadow: 0 0 0 3px #38d26b, 0 0 18px #38d26b; border-color: #38d26b !important; }
        .pcard { transition: box-shadow .12s ease, border-color .12s ease; }
        .volRow { display: flex; gap: 10px; align-items: center; justify-content: center; margin-top: 10px; color: #fff; }
        .volRow input { width: min(360px, 80%); }
        .btn.active { outline: 3px solid #fff; }
    </style>
</head>
<body>
<?php if ($isHost && dev_mode_on()): ?>
<button id="aiHostBtn" type="button" style="position:fixed;left:10px;bottom:10px;z-index:9999;padding:8px 12px;border-radius:8px;border:0;background:#6d28d9;color:#fff;font-weight:bold;cursor:pointer">🤖 KI-Moderation: aus</button>
<select id="hostTeamSel" style="position:fixed;left:250px;bottom:10px;z-index:9999;padding:8px;border-radius:8px;font-weight:bold"></select>
<?php endif; ?>
<img id="aiHostPic" src="/img/ai-host.png" alt="KI-Moderation" style="display:none;position:fixed;right:12px;top:12px;width:96px;height:96px;z-index:9998;border-radius:14px;box-shadow:0 4px 14px rgba(0,0,0,.5)">
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>

    <div class="topbar" style="margin-top: 50px;">
        <?php if ($isHost): ?>
            <button class="btn hostBtn" id="hostBtn" type="button">☰ Host-Menü</button>
            <button class="btn grey" id="undoBtn" type="button" style="display:none">↶ Rückgängig</button>
            <select id="roundSel" class="btn" <?= $currentMode === 'schnellmodus' ? 'style="display:none"' : '' ?>>
                <option value="1">Board 1</option>
                <option value="2">Board 2 (höhere Punkte)</option>
            </select>
        <?php endif; ?>
        <a href="/lobby.php">← Lobby</a>
    </div>

    <h1>Spielfeld – Raum <span id="roomCodeTxt" data-code="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?></span></h1>
    <?php if ($isGuest): ?>
        <div class="card small" id="gastHinweis"><strong>🎓 Du spielst als Gast. Deine Ergebnisse werden nicht gespeichert. Melde dich an, damit deine Statistik zählt.</strong></div>
    <?php endif; ?>
    <?php if ($isHost && $gastLink !== ''): ?>
        <div class="card small" id="joinBox" style="max-width:320px">
            <div id="joinQr" style="max-width:220px;background:#fff;padding:8px;border-radius:8px"></div>
            <p>Scanne den Code oder öffne den Gast-Link. Gäste können nur beitreten.</p>
            <label><input type="checkbox" id="hideCodeOn"> Raum-Code verbergen (Streamer)</label>
        </div>
    <?php endif; ?>

    <div class="turnBar" id="turnBar"></div>
    <div class="boardInfo" id="boardInfo"></div>

    <div class="boardWrap"><div class="board" id="board"></div></div>

    <div class="camBar">
        <button class="btn camBtn" id="camBtn" type="button">Kamera an</button>
        <button class="btn camBtn" id="micBtn" type="button">Mikrofon an</button>
        <button class="btn camBtn" id="fullBtn" type="button">Full Mute</button>
        <button class="btn camBtn" id="shareAudioBtn" type="button" style="display:none">🔊 Song für alle teilen</button>
        <select id="shareSrc" title="Audioquelle" style="display:none;max-width:260px;padding:6px;border-radius:8px;background:#3b2a6b;color:#fff;border:none;">
            <option value="">Tab-Audio (Browser-Fenster wählen)</option>
        </select>
        <span class="lkStatus" id="lkStatus"></span>
    </div>

    <div class="arena" id="arena"></div>

    <div class="zoom" id="zoom">
        <div class="zoomBox" id="zoomBox"></div>
        <button class="btn grey" id="zoomClose" type="button">✕ Schließen</button>
    </div>

    <div class="question" id="questionOverlay">
        <div class="qbox">
            <div class="qCategory" id="qCategory"></div>
            <div class="qText" id="qText"></div>
            <?php if ($isHost && dev_mode_on()): ?>
            <button id="kiSayBtn" type="button" style="margin-top:12px;padding:8px 14px;border-radius:8px;border:0;background:#15803d;color:#fff;font-weight:bold;cursor:pointer;pointer-events:auto">🔊 Frage vorlesen (Test)</button>
            <?php endif; ?>
            <img id="qImage" class="qImage" style="display:none" alt="Frage Bild" onclick="openImageZoom(this.src)">
            <div class="qPreview" id="qPreview" style="display:none">Vorschau – nur du siehst die Frage, bis du sie anzeigst.</div>
            <div class="qAnswer" id="qAnswer" style="display:none"></div>
            <div class="qButtons" id="qButtons" style="display:none"></div>
            <div class="qWait" id="qWait">Warte auf den Host …</div>
        </div>
    </div>

    <div class="image-zoom" id="imageZoom" onclick="closeImageZoom()">
        <img id="imageZoomSrc" src="" alt="Großansicht">
    </div>

    <div class="modal" id="hostModal">
        <div class="box">
            <h3>Host-Menü</h3>
            <div class="section">
                <strong>Teams</strong>
                <div id="hostTeams"></div>
                <form class="addTeam" id="addTeamForm">
                    <input type="text" id="newTeamName" maxlength="40" placeholder="Teamname" required>
                    <input type="color" id="newTeamColor" value="#22c55e">
                    <button class="btn small" type="submit">Team hinzufügen</button>
                </form>
            </div>
            <div class="section">
                <strong>Spieler zuordnen</strong>
                <div id="hostPlayers"></div>
            </div>
            <div class="section">
                <strong>Punkte korrigieren</strong>
                <div id="hostScores"></div>
                <div class="row"><button class="btn danger small" id="resetBtn" type="button">Punkte aller Teams auf 0</button></div>
                <div class="row"><button class="btn small" id="podiumBtn" type="button">🏆 Podium zeigen</button></div>
            </div>
            <button class="btn block grey" id="hostClose" type="button">Schließen</button>
        </div>
    </div>

    <div class="modal" id="picker">
        <div class="box">
            <h3 id="pickerTitle"></h3>
            <div id="pickerList"></div>
            <button class="btn block grey" id="pickerClose" type="button">Abbrechen</button>
        </div>
    </div>

    <div class="modal" id="keepDialog">
        <div class="box">
            <h3>Punkte behalten?</h3>
            <p>Die Kategorie wird getauscht. Sollen die bisher erspielten Punkte bleiben?</p>
            <button class="btn block" id="keepYes" type="button">Punkte behalten</button>
            <button class="btn block danger" id="keepNo" type="button">Punkte zurücksetzen</button>
            <button class="btn block grey" id="keepCancel" type="button">Abbrechen</button>
        </div>
    </div>

    <script src="/js/vendor/qrcode.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.js"></script>
    <script>
        const roomCode = <?= json_encode($code) ?>;
        const myId = <?= json_encode($user['id']) ?>;
        const myName = <?= json_encode($user['name'] ?? $user['username']) ?>;
        const isHost = <?= json_encode($isHost) ?>;
        // Streamer-Modus: Raumcode ausblenden (Einstellung merkt sich der Browser)
        (function () {
            const txt = document.getElementById('roomCodeTxt');
            let hide = false;
            try { hide = localStorage.getItem('kr_hide_code') === '1'; } catch (e) {}
            const box = document.getElementById('hideCodeOn');
            const setHide = (on) => { if (txt) txt.textContent = on ? '•••••' : txt.dataset.code; };
            if (box) box.checked = hide;
            setHide(hide);
            if (box) box.addEventListener('change', () => {
                try { localStorage.setItem('kr_hide_code', box.checked ? '1' : '0'); } catch (e) {}
                setHide(box.checked);
            });
            const qrEl = document.getElementById('joinQr');
            if (qrEl && typeof qrcode === 'function') {
                const q = qrcode(0, 'M');
                q.addData(<?= json_encode($gastLink) ?>);
                q.make();
                qrEl.innerHTML = q.createSvgTag(4, 2, 'QR-Code zum Beitritt');
            }
        })();
        const DEV_JUDGE = <?= json_encode(dev_mode_on() && $isHost) ?>;
        const IS_TEST = <?= json_encode(!empty($user['test'])) ?>;

        const POINTS_BOARD_1 = [100, 200, 300, 500];
        const POINTS_BOARD_2 = [200, 400, 600, 1000];

        const LK = window.LivekitClient;
        const IS_MOBILE = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);

        const ERRORS = {
            busy: 'Es ist gerade schon eine Frage offen.',
            played: 'Dieses Feld wurde schon gespielt.',
            slot: 'Für diese Spalte ist noch keine Kategorie gesetzt.',
            category_used: 'Diese Kategorie liegt schon in der anderen Runde. Bitte eine andere wählen.',
            noquestion: 'FEHLER: In dieser Kategorie fehlt eine Frage für diesen Punktwert! Bitte in fragen.php anlegen.',
            noactive: 'Es ist gerade keine Frage offen.',
            input: 'Ungültige Eingabe.',
            host: 'Nur der Host darf das.',
            turn: 'Nur das Team, das gerade dran ist, darf die Frage wählen.',
            login: 'Bitte neu einloggen.',
            room: 'Raum nicht gefunden.',
            team_name: 'Teamname: 1 bis 40 Zeichen.',
            color: 'Ungültige Farbe.',
            team_max: 'Maximal 8 Teams sind möglich.',
            team_last: 'Mindestens ein Team muss bestehen bleiben.',
            no_joker: 'Dieses Team hat seinen Joker bereits verbraucht.',
        };

        const boardEl = document.getElementById('board');
        const boardInfo = document.getElementById('boardInfo');
        const turnBar = document.getElementById('turnBar');
        const picker = document.getElementById('picker');
        const pickerTitle = document.getElementById('pickerTitle');
        const pickerList = document.getElementById('pickerList');
        const keepDialog = document.getElementById('keepDialog');
        const overlay = document.getElementById('questionOverlay');
        const qButtons = document.getElementById('qButtons');
        const arena = document.getElementById('arena');
        const zoom = document.getElementById('zoom');
        const zoomBox = document.getElementById('zoomBox');
        const camBtn = document.getElementById('camBtn');
        const micBtn = document.getElementById('micBtn');
        const lkStatus = document.getElementById('lkStatus');
        const hostModal = document.getElementById('hostModal');
        const hostTeams = document.getElementById('hostTeams');
        const hostPlayers = document.getElementById('hostPlayers');
        const hostScores = document.getElementById('hostScores');
        const shareAudioBtn = document.getElementById('shareAudioBtn');
        const fullBtn = document.getElementById('fullBtn');

        if (isHost && shareAudioBtn) shareAudioBtn.style.display = '';
        async function fillShareSources() {
            const sel = document.getElementById('shareSrc');
            if (!sel || !navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
            const cur = sel.value;
            const devs = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'audioinput');
            sel.innerHTML = '';
            sel.append(new Option('Tab-Audio (Browser-Fenster wählen)', ''));
            for (const d of devs) sel.append(new Option(d.label || 'Audiogerät', d.deviceId));
            sel.value = cur;
        }
        if (isHost && document.getElementById('shareSrc')) {
            document.getElementById('shareSrc').style.display = '';
            document.getElementById('shareSrc').addEventListener('focus', fillShareSources);
            fillShareSources();
        }

        let state = null;
        let players = [];
        let lastCamSig = '';
        let pending = null;
        let hostSig = '';
        let zoomId = null;

        let buzzKey = '';
        let serverOffset = 0;           // Server-Zeit minus Browser-Zeit (ms), kommt aus board_api
        let buzzBatch = null;           // Buzzer, die innerhalb eines kurzen Fensters eintreffen
        let buzzWinner = null;
        // KI-Richter (Test): getippte Antworten werden automatisch bewertet
        const wrongTeams = {};   // qKey -> Set(team_id), die falsch lagen
        let judgeSeen = 0, answerSent = null, judgeTimer = null, judgeBusy = false;
        function judgeOn() { return Date.now() - judgeSeen < 8000; }
        function publish(msg) {
            if (room) room.localParticipant.publishData(new TextEncoder().encode(JSON.stringify(msg)), { reliable: true }).catch(() => {});
        }
        function markWrong(key, teamId) { (wrongTeams[key] = wrongTeams[key] || new Set()).add(teamId); }
        function sendAnswer(text, mode = 'steal') {
            const ans = { t: 'answer', mode, key: qKey(), id: myId, name: myName, team_id: state.myTeamId, text };
            publish(ans);
            if (isHost) kiRichten(ans);   // Host spielt selbst: der Host-Browser bewertet die eigene Antwort
            answerSent = qKey();
            renderQuestion();
        }
        // Host: richtet die Antwort des Buzzer-Gewinners und sendet Ergebnis
        async function kiRichten(msg) {
            if (!isHost || judgeBusy || !state || !state.active) return;
            judgeBusy = true;
            clearTimeout(judgeTimer);
            const mode = msg.mode || 'steal';
            try {
                const body = new URLSearchParams({ code: roomCode, question: state.active.question || '', solution: state.active.answer || '', answer: msg.text || '' });
                // Mit Zeitlimit: hängt die Bewertung, bleibt die Sperre sonst für immer aktiv
                const ctrl = new AbortController();
                const to = setTimeout(() => ctrl.abort(), 20000);
                let j;
                try {
                    const r = await fetch('/ki_richter.php', { method: 'POST', body, cache: 'no-store', signal: ctrl.signal });
                    j = await r.json();
                } catch (err) {
                    j = { ok: false, error: 'Keine gültige Antwort vom Server: ' + (err && err.message ? err.message : 'unbekannt') };
                } finally { clearTimeout(to); }
                if (!j || !j.ok) {
                    // Bewertung ist fehlgeschlagen: niemand wird bestraft, das Team darf nochmal abschicken
                    judgeBusy = false;
                    if (answerSent === msg.key || answerSent === qKey()) answerSent = null;
                    const grund = (j && j.error) ? j.error : 'unbekannt';
                    console.error('KI-Richter Fehler:', grund);
                    publish({ t: 'ki_say', text: 'Die Bewertung hat gerade nicht geklappt. Bitte nochmal abschicken.' });
                    judgeError = grund;
                    renderQuestion();
                    return;
                }
                const richtig = !!j.richtig;
                if (mode === 'main') {
                    if (richtig) {
                        await fetch('/modes/punkte/board_api.php', { method: 'POST', body: new URLSearchParams({ code: roomCode, action: 'resolve', mode: 'right', steal_mode: 'none' }), cache: 'no-store' });
                        publish({ t: 'ki_result', richtig: true, name: msg.name, grund: j.grund || '' });
                        buzzWinner = null;
                        refresh();
                    } else {
                        // Falsch: das Team am Zug verliert Punkte, der Buzzer geht an die anderen Teams
                        resolveMain = 'wrong';
                        markWrong(msg.key, msg.team_id);
                        publish({ t: 'buzz_wrong', key: msg.key, id: msg.id, team_id: msg.team_id, name: msg.name, grund: j.grund || '' });
                        buzzWinner = null;
                        aiStep = { key: qKey(), phase: 'busy', t: Date.now() };
                        await openBuzzer();
                        aiStep = { key: qKey(), phase: 'buzzing', t: Date.now() };
                        renderQuestion();
                    }
                } else if (richtig) {
                    await fetch('/modes/punkte/board_api.php', { method: 'POST', body: new URLSearchParams({ code: roomCode, action: 'resolve', mode: resolveMain || 'none', steal_team_id: String(msg.team_id), steal_mode: 'right' }), cache: 'no-store' });
                    publish({ t: 'ki_result', richtig: true, name: msg.name, grund: j.grund || '' });
                    buzzWinner = null;
                    refresh();
                } else {
                    // Falsche Klau-Antwort: die Frage ist damit beendet
                    await fetch('/modes/punkte/board_api.php', { method: 'POST', body: new URLSearchParams({ code: roomCode, action: 'resolve', mode: resolveMain || 'none', steal_mode: 'none' }), cache: 'no-store' });
                    publish({ t: 'ki_result', richtig: false, name: msg.name, grund: j.grund || '' });
                    buzzWinner = null;
                    refresh();
                }
            } catch (e) {
            } finally { judgeBusy = false; }
        }
        // Host: kein Ergebnis nach 25 Sekunden zählt als falsch
        function startJudgeTimeout(msg) {
            if (!isHost) return;
            clearTimeout(judgeTimer);
            judgeTimer = setTimeout(() => {
                if (buzzWinner && buzzWinner.id === msg.id && buzzWinner.key === msg.key) {
                    markWrong(msg.key, msg.team_id);
                    publish({ t: 'buzz_wrong', key: msg.key, id: msg.id, team_id: msg.team_id, name: msg.name, grund: 'Zeit abgelaufen' });
                    buzzWinner = null;
                    renderQuestion();
                }
            }, 25000);
        }
        // Host (Developer): meldet sich, damit die Spieler das Textfeld sehen
        if (DEV_JUDGE) setInterval(() => publish({ t: 'judge' }), 3000);
        // Host spielt mit: nur wenn die KI moderiert und der Host einem Team zugeordnet ist
        function hostPlays() { return isHost && !!state && !!state.aiHost && state.myTeamId > 0; }
        function viewAsPlayer() { return !isHost || hostPlays(); }

        // KI-Moderation (Test): der Host-Browser spielt die Moderation, solange er offen ist
        let aiStep = { key: null, phase: null, t: 0 };
        async function aiSay(kind, fallback, context) {
            let text = fallback;
            try {
                const r = await fetch('/ki_text.php', { method: 'POST', body: new URLSearchParams({ code: roomCode, kind, context, fallback }), cache: 'no-store' });
                const j = await r.json();
                if (j.ok && j.text) text = j.text;
            } catch (e) {}
            kiSprechen(text);
            publish({ t: 'ki_say', text });
        }
        async function aiTick() {
            if (!(DEV_JUDGE && state && state.aiHost)) return;
            const a = state.active;
            if (!a) { aiStep = { key: null, phase: null, t: 0 }; resolveMain = null; return; }
            const k = qKey();
            if (aiStep.key !== k) aiStep = { key: k, phase: 'open', t: Date.now() };
            const age = Date.now() - aiStep.t;
            if (aiStep.phase === 'open') {
                // Warten auf den Confirm-Button: erst dann wird die Frage für alle gezeigt
                if (a.revealed) {
                    aiStep = { key: k, phase: 'busy', t: Date.now() };
                    await aiSay('Frage ankündigen', `Die Frage für ${a.points} Punkte kommt.`, `Kategorie ${a.category}, ${a.points} Punkte`);
                    aiStep = { key: k, phase: 'revealed', t: Date.now() };
                }
            } else if (aiStep.phase === 'revealed' && age > 2500) {
                aiStep = { key: k, phase: 'busy', t: Date.now() };
                kiSprechen(a.question || '');
                publish({ t: 'ki_say', text: a.question || '' });
                await new Promise(r => setTimeout(r, 2500));
                aiStep = { key: k, phase: 'answering', t: Date.now() };
            } else if (aiStep.phase === 'answering' && age > 40000) {
                // Team am Zug antwortet nicht: falsch, Buzzer frei für die anderen
                aiStep = { key: k, phase: 'busy', t: Date.now() };
                resolveMain = 'wrong';
                markWrong(k, state.turnTeamId);
                await aiSay('Zeit ist um', 'Die Zeit ist um. Der Buzzer ist frei.', 'Keine Antwort vom Team am Zug');
                await openBuzzer();
                aiStep = { key: k, phase: 'buzzing', t: Date.now() };
            } else if (aiStep.phase === 'buzzing' && !buzzWinner && age > 20000) {
                aiStep = { key: k, phase: 'busy', t: Date.now() };
                await aiSay('Zeit ist um', `Die Zeit ist um. Die Lösung lautet: ${a.answer || ''}`, `Lösung: ${a.answer || ''}`);
                await fetch('/modes/punkte/board_api.php', { method: 'POST', body: new URLSearchParams({ code: roomCode, action: 'resolve', mode: resolveMain || 'none', steal_mode: 'none' }), cache: 'no-store' });
                broadcastRefresh();
                aiStep = { key: k, phase: 'done', t: Date.now() };
                refresh();
            }
        }
        if (DEV_JUDGE) setInterval(aiTick, 1500);

        // Bild der KI oben rechts: für alle Spieler, sobald die KI moderiert
        setInterval(() => {
            const pic = document.getElementById('aiHostPic');
            if (pic && state) pic.style.display = state.aiHost ? 'block' : 'none';
        }, 1000);

        // Toggle für Host (Developer)
        document.addEventListener('DOMContentLoaded', () => {
            const ab = document.getElementById('aiHostBtn');
            if (!ab) return;
            const sel = document.getElementById('hostTeamSel');
            let teamSig = '';
            const sync = () => {
                if (!state) return;
                ab.textContent = state.aiHost ? '🤖 KI-Moderation an (klicken = übernehmen)' : '🤖 KI-Moderation: aus';
                document.getElementById('aiHostPic').style.display = state.aiHost ? 'block' : 'none';
                const sig = JSON.stringify(state.teams.map(t => [t.id, t.name]));
                if (sig !== teamSig) {
                    teamSig = sig;
                    sel.innerHTML = '';
                    sel.append(new Option('Ich spiele nicht mit', '0'));
                    for (const t of state.teams) sel.append(new Option('Ich spiele mit: ' + t.name, String(t.id)));
                }
                sel.value = String(state.myTeamId || 0);
            };
            setInterval(sync, 1000);
            sel.addEventListener('change', async () => {
                const r = await api('host_team_set', { team_id: sel.value });
                if (!r.ok) alert(r.error || 'Nicht möglich.');
                refresh();
            });
            ab.addEventListener('click', async () => {
                const on = state && state.aiHost ? '' : '1';
                const r = await api('ai_host_set', { on });
                if (!r.ok) alert(r.error || 'Nicht möglich.');
                refresh();
            });
        });

        let resolveMain = null;
        let resolveSteal = 'none';
        let resolveStealTeam = null;

        function openImageZoom(src) {
            if (!src) return;
            document.getElementById('imageZoomSrc').src = src;
            document.getElementById('imageZoom').style.display = 'flex';
        }
        function closeImageZoom() {
            document.getElementById('imageZoom').style.display = 'none';
            document.getElementById('imageZoomSrc').src = '';
        }

        function el(tag, cls = '', text = '') {
            const e = document.createElement(tag);
            if (cls) e.className = cls;
            if (text) e.textContent = text;
            return e;
        }
        function makeBtn(label, cls, onClick) {
            const b = el('button', cls, label);
            b.type = 'button';
            b.addEventListener('click', onClick);
            return b;
        }
        function choiceBtn(label, cls, selected, onClick) {
            return makeBtn(label, cls + (selected ? ' sel' : ''), onClick);
        }
        function rememberFlag(name, on) {
            try { if (on) sessionStorage.setItem(name, '1'); else sessionStorage.removeItem(name); } catch (e) {}
        }
        function wasFlagOn(name) { try { return sessionStorage.getItem(name) === '1'; } catch (e) { return false; } }

        // ---- API: Host-Aktionen senden zusätzlich ein "refresh"-Signal an alle ----
        async function api(action, data = {}) {
            const body = new URLSearchParams({ code: roomCode, action, ...data });
            try {
                const res = await fetch('/modes/punkte/board_api.php', { method: 'POST', body, cache: 'no-store' });
                if (res.ok) return { ok: true };
                const json = await res.json().catch(() => ({}));
                return { ok: false, error: ERRORS[json.error] || json.fatal || 'Fehler beim Speichern.', code: json.error, raw: json };
            } catch (e) {
                return { ok: false, error: 'Netzwerkfehler.' };
            }
        }

        // Broadcast an ALLE (LiveKit DataReceived)
        function broadcast(payload) {
            if (!room) return;
            try {
                room.localParticipant.publishData(
                    new TextEncoder().encode(JSON.stringify(payload)),
                    { reliable: true }
                ).catch(() => {});
            } catch (e) {}
        }

        // Triggert einen Refresh bei allen anderen Clients
        function broadcastRefresh() {
            broadcast({ t: 'refresh' });
        }

        async function refresh() {
            try {
                const res = await fetch('/modes/punkte/board_api.php?code=' + encodeURIComponent(roomCode), { cache: 'no-store' });
                if (res.ok) {
                    const text = await res.text();
                    try {
                        state = JSON.parse(text);
                        if (state.serverNow) serverOffset = state.serverNow - Date.now();
                        render();
                    }
                    catch (err) {
                        console.error("API JSON Fehler:", text);
                        if (!state) { state = { round: 1, teams: [], played: [], active: null, board: [], categories: [] }; render(); }
                    }
                }
            } catch (e) {}
        }
        async function refreshPlayers() {
            try {
                const res = await fetch('/api/players.php?code=' + encodeURIComponent(roomCode), { cache: 'no-store' });
                if (res.ok) { players = await res.json(); drawCams(); maybeRenderHostMenu(); }
            } catch (e) {}
            setTimeout(refreshPlayers, 2000);
        }

        function renderUndo() {
            const b = document.getElementById('undoBtn');
            if (b) b.style.display = state.canUndo && !state.active ? '' : 'none';
        }
        if (isHost) {
            document.getElementById('undoBtn').addEventListener('click', async () => {
                if (!confirm('Letzte Auflösung rückgängig machen? Punkte und Zug werden zurückgesetzt.')) return;
                const r = await api('undo');
                if (!r.ok) alert(r.error);
                refresh(); broadcastRefresh();
            });
        }

        function render() {
            if (!state) return;
            renderTurn(); renderBoardInfo(); renderUndo(); renderBoard(); renderQuestion(); maybeRenderHostMenu(); drawCams();
        }

        function renderTurn() {
            if (!state.teams) return;
            const t = state.teams.find(x => x.id === state.turnTeamId);
            if (!t) { turnBar.style.display = 'none'; return; }
            turnBar.style.display = 'block';
            turnBar.style.background = t.color;
            let text = `🎯 Dran: ${t.name}`;
            if (state.active && state.active.jokerActive) text += ` 🃏 (Joker aktiv: ${state.active.points} Punkte)`;
            else if (!isHost && state.canPick) text += ' – das seid ihr, wählt eine Frage';
            else if (isHost && state.canPick) text += ' (Wähle eine Frage)';
            turnBar.textContent = text;
        }
        function renderBoardInfo() {
            if (!state) return;
            boardInfo.innerHTML = '';
            boardInfo.append(el('b', '', `Board ${state.round || 1}`));
            if (isHost) {
                const roundSel = document.getElementById('roundSel');
                if (roundSel) roundSel.value = String(state.round);
            }
        }
        function renderBoard() {
            boardEl.innerHTML = '';
            if (!state || !state.round) { boardEl.innerHTML = '<p style="color:red">Lade Spieldaten...</p>'; return; }
            const boardData = state.board || [];
            const playedData = state.played || [];

            for (let slot = 0; slot < 6; slot++) {
                const entry = boardData.find(b => b.slot === slot) || null;
                const head = el('div', 'head' + (isHost ? ' clickable' : ''), entry ? entry.name : (isHost ? '+ Kategorie wählen' : '—'));
                if (isHost) head.addEventListener('click', () => openPicker(slot, entry));
                boardEl.append(head);
            }
            const currentPoints = state.round === 1 ? POINTS_BOARD_1 : POINTS_BOARD_2;
            const playedKeys = new Set(playedData.map(p => p.slot + ':' + p.points));
            for (const base of currentPoints) {
                for (let slot = 0; slot < 6; slot++) {
                    const entry = boardData.find(b => b.slot === slot) || null;
                    const done = playedKeys.has(slot + ':' + base);
                    const isOpen = !!state.active && state.active.slot === slot && state.active.base === base;
                    const canOpen = state.canPick && entry && !done && !state.active;
                    const canUnplay = isHost && done;
                    const cell = el('div', 'pts' + (done ? ' played' : '') + (isOpen ? ' open' : '') + (canOpen || canUnplay ? ' clickable' : ''), done ? '✓' : String(base));
                    if (canOpen) cell.addEventListener('click', () => openQuestion(slot, base, cell));
                    if (canUnplay) { cell.title = 'Klicken, um das Feld für eine Wiederholung freizugeben'; cell.addEventListener('click', () => unplayField(slot, base)); }
                    boardEl.append(cell);
                }
            }
        }

        function qKey() { const a = state && state.active; return a ? a.slot + ':' + a.points + ':' + a.category : ''; }

        // KI-Testspieler (nur Testkonten): drückt nach kurzer Zeit den Buzzer und antwortet über die KI
        let kiAnswer = null;
        let kiBuzzTimer = null;
        let kiAnsweredKey = null;
        function kiMaybe() {
            if (!IS_TEST || isHost || !state || !state.active) return;
            if (canBuzz() && !kiBuzzTimer) {
                kiBuzzTimer = setTimeout(() => { kiBuzzTimer = null; if (canBuzz()) sendBuzz(); }, 2000 + Math.random() * 3000);
            }
            if (buzzWinner && buzzWinner.id === myId && kiAnsweredKey !== qKey()) {
                kiAnsweredKey = qKey();
                kiAnswerNow();
            }
        }
        async function kiAnswerNow() {
            const key = qKey();
            const body = new URLSearchParams({ code: roomCode, question: state.active.question || '' });
            try {
                const res = await fetch('/modes/punkte/ki_testspieler.php', { method: 'POST', body, cache: 'no-store' });
                const j = await res.json();
                if (!j.ok) { logShare('KI-Testspieler: ' + j.error); return; }
                kiAnswer = { key, text: j.answer };
                if (room) room.localParticipant.publishData(new TextEncoder().encode(JSON.stringify({ t: 'ki_answer', key, text: j.answer })), { reliable: true }).catch(() => {});
                renderQuestion();
            } catch (e) { logShare('KI-Testspieler: ' + e.message); }
        }

        // ---- Richter-Ergebnis mit Abstimmung, Live-Reaktionen ----
        const judgeVotes = {};   // key => { gnaedig: Set, streng: Set }
        function showJudgeBanner(msg) {
            let box = document.getElementById('judgeBanner');
            if (!box) {
                box = document.createElement('div');
                box.id = 'judgeBanner';
                box.style.cssText = 'position:fixed;left:50%;bottom:70px;transform:translateX(-50%);z-index:9998;background:#2c1f55;color:#fff;padding:12px 16px;border-radius:14px;max-width:92%;text-align:center;box-shadow:0 6px 20px rgba(0,0,0,.4)';
                document.body.appendChild(box);
            }
            const key = qKey() + ':' + (msg.name || '') + ':' + Date.now();
            judgeVotes[key] = { gnaedig: new Set(), streng: new Set() };
            const titel = msg.richtig ? `✅ Richtig, ${msg.name || ''}!` : `❌ Leider daneben, ${msg.name || ''}`;
            box.innerHTML = '';
            const t1 = document.createElement('div'); t1.style.fontWeight = 'bold'; t1.textContent = titel;
            const t2 = document.createElement('div'); t2.style.opacity = '.9'; t2.style.margin = '6px 0'; t2.textContent = msg.grund ? '🤖 ' + msg.grund : '';
            const row = document.createElement('div'); row.style.display = 'flex'; row.style.gap = '8px'; row.style.justifyContent = 'center';
            const counts = { gnaedig: 0, streng: 0 };
            const bG = document.createElement('button'), bS = document.createElement('button');
            bG.className = 'btn grey'; bS.className = 'btn grey';
            const paint = () => {
                bG.textContent = `🙏 Gnädig (${judgeVotes[key].gnaedig.size})`;
                bS.textContent = `😤 Zu streng (${judgeVotes[key].streng.size})`;
            };
            const vote = (v) => { publish({ t: 'ki_vote', key, v, id: myId }); };
            bG.onclick = () => vote('gnaedig');
            bS.onclick = () => vote('streng');
            paint();
            row.append(bG, bS);
            box.append(t1, t2, row);
            box.dataset.key = key;
            clearTimeout(box._hide);
            box._hide = setTimeout(() => box.remove(), 20000);
        }
        function onJudgeVote(msg) {
            const box = document.getElementById('judgeBanner');
            if (!box || box.dataset.key !== msg.key || !judgeVotes[msg.key]) return;
            const other = msg.v === 'gnaedig' ? 'streng' : 'gnaedig';
            judgeVotes[msg.key][other].delete(msg.id);
            judgeVotes[msg.key][msg.v].add(msg.id);
            const btns = box.querySelectorAll('button');
            if (btns[0]) btns[0].textContent = `🙏 Gnädig (${judgeVotes[msg.key].gnaedig.size})`;
            if (btns[1]) btns[1].textContent = `😤 Zu streng (${judgeVotes[msg.key].streng.size})`;
        }
        const REAKTIONEN = [['👏', 'Applaus'], ['😅', 'Zu knapp!'], ['🤖', 'KI-Verdacht']];
        function createReactionBar() {
            if (document.getElementById('reactBar')) return;
            const bar = document.createElement('div');
            bar.id = 'reactBar';
            bar.style.cssText = 'position:fixed;right:12px;bottom:12px;z-index:9997;display:flex;gap:6px';
            REAKTIONEN.forEach(([emoji, text]) => {
                const b = document.createElement('button');
                b.className = 'btn grey';
                b.textContent = emoji;
                b.title = text;
                b.onclick = () => { publish({ t: 'react', emoji, text, name: myName }); showReaction(emoji, text, myName); };
                bar.appendChild(b);
            });
            document.body.appendChild(bar);
        }
        // Sound-Stinger ohne Dateien: kurze Töne per Web Audio (erst nach einem Klick des Nutzers hörbar)
        let audioCtx = null;
        function stinger(freqs) {
            try {
                audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
                let t = audioCtx.currentTime;
                freqs.forEach(f => {
                    const o = audioCtx.createOscillator(), g = audioCtx.createGain();
                    o.frequency.value = f; o.type = 'triangle';
                    g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.2, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.18);
                    o.connect(g); g.connect(audioCtx.destination); o.start(t); o.stop(t + 0.2);
                    t += 0.12;
                });
            } catch (e) {}
        }
        const STINGER = { 'Applaus': [523, 659, 784], 'Zu knapp!': [440, 370], 'KI-Verdacht': [300, 260, 300] };
        function showReaction(emoji, text, name) {
            if (STINGER[text]) stinger(STINGER[text]);
            const f = document.createElement('div');
            f.textContent = `${emoji} ${text}${name ? ' – ' + name : ''}`;
            f.style.cssText = 'position:fixed;left:50%;top:18%;transform:translateX(-50%);z-index:9999;background:rgba(0,0,0,.6);color:#fff;padding:10px 16px;border-radius:12px;font-size:22px;font-weight:bold;pointer-events:none;transition:opacity .6s';
            document.body.appendChild(f);
            setTimeout(() => { f.style.opacity = '0'; }, 1800);
            setTimeout(() => f.remove(), 2500);
        }
        createReactionBar();

        // Antwortfeld: dasselbe Element bleibt über alle Neuzeichnungen erhalten (Text und Fokus bleiben)
        let answerInp = null;
        let judgeError = '';   // letzter Fehler der KI-Bewertung (wird dem Host angezeigt)
        let answerFocus = false;
        function answerField(key, onSend) {
            if (!answerInp || answerInp.dataset.key !== key) {
                const inp = document.createElement('input');
                inp.dataset.key = key;
                inp.maxLength = 200;
                inp.placeholder = 'Deine Antwort';
                inp.autocomplete = 'off';
                inp.style.cssText = 'padding:10px;border-radius:8px;border:0;font-size:18px;min-width:220px';
                inp.addEventListener('focus', () => { answerFocus = true; });
                inp.addEventListener('blur', () => { answerFocus = false; });
                inp.addEventListener('keydown', (e) => { if (e.key === 'Enter' && inp.value.trim()) inp._send(inp.value.trim()); });
                answerInp = inp;
            }
            const inp = answerInp;
            inp._send = onSend;
            const btn = makeBtn('Abschicken', 'btn', () => { if (inp.value.trim()) inp._send(inp.value.trim()); });
            if (answerFocus) setTimeout(() => inp.focus(), 0);
            return [inp, btn];
        }

        function renderQuestion() {
            const a = state.active;
            const key = qKey();
            if (key !== buzzKey) { buzzKey = key; buzzWinner = null; resolveMain = null; resolveSteal = 'none'; resolveStealTeam = null; }

            if (!a || (!isHost && !a.revealed)) { overlay.style.display = 'none'; return; }

            overlay.style.display = 'flex';
            document.getElementById('qCategory').textContent = `${a.category} · ${a.points} Punkte` + (state.aiHost ? ' · 🤖 KI-Moderation' : '');
            document.getElementById('qText').textContent = a.question || '';
            if (isHost && judgeError) document.getElementById('qText').textContent += '\n\nKI-Fehler: ' + judgeError;
            if (isHost && !hostPlays() && kiAnswer && kiAnswer.key === qKey()) document.getElementById('qText').textContent += '\n\nKI-Antwort: ' + kiAnswer.text;
            kiMaybe();

            const img = document.getElementById('qImage');
            const oldMedia = document.getElementById('qMedia'); if (oldMedia) oldMedia.remove();
            img.style.display = 'none'; img.src = '';
            document.getElementById('qSpotify')?.remove();
            const spotifyEmbed = (u) => {
                const m = /open\.spotify\.com\/(?:intl-[a-z]+\/)?(track|album|playlist)\/([A-Za-z0-9]+)/.exec(u || '');
                return m ? `https://open.spotify.com/embed/${m[1]}/${m[2]}?utm_source=generator` : null;
            };
            const embed = isHost ? spotifyEmbed(a.spotify_url) : null;
            if (embed) {
                const sp = document.createElement('iframe');
                sp.id = 'qSpotify'; sp.src = embed; sp.width = '100%'; sp.height = '152';
                sp.allow = 'autoplay; clipboard-write; encrypted-media; picture-in-picture'; sp.loading = 'eager';
                sp.style.cssText = 'border:0;border-radius:12px;margin-top:16px;max-width:520px;';
                img.after(sp);
            }

            const url = (a.image_url || '').trim();
            const ext = url.split('?')[0].split('.').pop().toLowerCase();
            if (url !== '') {
                if (['mp4','webm'].includes(ext)) {
                    const v = document.createElement('video');
                    v.id = 'qMedia'; v.src = url; v.controls = true; v.autoplay = true; v.playsInline = true;
                    v.style.cssText = 'max-height:40vh;max-width:100%;border-radius:12px;margin-top:16px;';
                    img.after(v);
                } else if (['mp3','wav','ogg','m4a'].includes(ext)) {
                    const au = document.createElement('audio');
                    au.id = 'qMedia'; au.src = url; au.controls = true; au.autoplay = true;
                    au.style.cssText = 'width:100%;margin-top:16px;';
                    img.after(au);
                } else {
                    img.onerror = function() { this.style.display = 'none'; };
                    img.src = url; img.style.display = 'block';
                }
            }

            const ans = document.getElementById('qAnswer');
            if (isHost && !hostPlays() && a.answer) { ans.style.display = ''; ans.textContent = 'Antwort: ' + a.answer; }
            else ans.style.display = 'none';

            document.getElementById('qPreview').style.display = (isHost && !a.revealed) ? '' : 'none';
            document.getElementById('qWait').style.display = 'none';

            // Eingetippte Antwort merken, damit sie beim Neuzeichnen nicht verschwindet
            qButtons.innerHTML = ''; qButtons.style.display = 'flex';
            // Host, der nicht mitspielt – oder mitspielt, aber vor dem Aufdecken bei KI-Moderation (Confirm-Button)
            if (isHost && (!hostPlays() || (state.aiHost && !a.revealed))) {
                if (!a.revealed) qButtons.append(state.aiHost ? makeBtn('✅ Confirm – Frage anzeigen', 'btn hostBtn', revealQuestion) : makeBtn('Für alle anzeigen', 'btn', revealQuestion));
                else {
                    if (!a.timer_started_at && !a.timerPaused) qButtons.append(makeBtn('⏱ 20s Timer starten', 'btn hostBtn', startTimer));
                    else if (a.timerPaused) qButtons.append(makeBtn('▶ Timer weiter', 'btn hostBtn', () => timerAction('timer_resume')));
                    else qButtons.append(makeBtn('⏸ Timer pausieren', 'btn grey', () => timerAction('timer_pause')));
                    qButtons.append(makeBtn(hostHearAll ? '🎧 Nur Dran-Team hören' : '🎧 Alle Teams hören', 'btn grey', () => { hostHearAll = !hostHearAll; applyAudio(); renderQuestion(); }));
                    const bz = makeBtn(a.buzzOpen ? '🔔 Buzzer läuft' : '🔔 Buzzer freigeben', 'btn hostBtn', openBuzzer);
                    bz.disabled = !!a.buzzOpen; qButtons.append(bz);
                    qButtons.append(makeBtn('🙈 Frage verbergen', 'btn grey', hideQuestion));
                    qButtons.append(buildResolvePanel(a));
                }
                qButtons.append(makeBtn('Abbrechen', 'btn grey', cancelQuestion));
            } else {
                // Team am Zug: die Auswahl wurde schon beim Wählen bestätigt, also direkt tippen (ohne Buzzer)
                if (state.aiHost && a.revealed && !buzzWinner && state.myTeamId && state.myTeamId === state.turnTeamId && resolveMain !== 'wrong') {
                    if (answerSent === qKey()) qButtons.append(el('div', 'buzzInfo', 'Antwort gesendet – die KI bewertet …'));
                    else qButtons.append(...answerField(key, (t) => sendAnswer(t, 'main')));
                } else if (buzzWinner && buzzWinner.id === myId) {
                    if (answerSent === qKey()) qButtons.append(el('div', 'buzzInfo', 'Antwort gesendet – die KI bewertet …'));
                    else qButtons.append(...answerField(key, (t) => sendAnswer(t)));
                } else if (buzzWinner) {
                    const text = buzzWinner.id === myId ? '🔔 Du hast zuerst gedrückt!' : `🔔 ${buzzWinner.name} (${buzzWinner.team}) hat zuerst gedrückt`;
                    qButtons.append(el('div', 'buzzInfo', text));
                } else if (canBuzz()) {
                    qButtons.append(makeBtn('🔔 BUZZER', 'btn buzz', sendBuzz));
                } else if (state.myTeamId && state.myTeamId === state.turnTeamId) {
                    qButtons.append(el('div', 'buzzInfo', 'Ihr seid dran – beantwortet die Frage laut.'));
                    if (!state.jokerActive && state.myJokerAvailable) qButtons.append(makeBtn('🃏 Joker spielen (Punkte verdoppeln)', 'btn hostBtn', playJoker));
                } else {
                    qButtons.append(el('div', 'buzzInfo', a.buzzOpen ? 'Warte auf die Auflösung …' : 'Warte, bis der Host den Buzzer freigibt …'));
                }
            }
        }

        function buildResolvePanel(a) {
            const wrap = el('div', 'resolve');
            const turn = state.teams.find(t => t.id === state.turnTeamId);
            const lose = Math.floor(a.points / 2);
            const half = Math.floor(a.points / 2);
            wrap.append(el('div', 'rlabel', `Team dran: ${turn ? turn.name : '–'}`));
            const r1 = el('div', 'row'); r1.style.justifyContent = 'center';
            r1.append(
                choiceBtn(`✓ richtig +${a.points}`, 'btn', resolveMain === 'right', () => { resolveMain = 'right'; renderQuestion(); }),
                choiceBtn(`✗ falsch −${lose}`, 'btn danger', resolveMain === 'wrong', () => { resolveMain = 'wrong'; renderQuestion(); }),
                choiceBtn('keine Antwort', 'btn grey', resolveMain === 'none', () => { resolveMain = 'none'; renderQuestion(); }),
            );
            wrap.append(r1);
            const others = state.teams.filter(t => t.id !== state.turnTeamId);
            const defaultSteal = buzzWinner && buzzWinner.team_id && buzzWinner.team_id !== state.turnTeamId ? buzzWinner.team_id : 0;
            const stealId = resolveStealTeam !== null ? resolveStealTeam : defaultSteal;
            if (others.length) {
                wrap.append(el('div', 'rlabel', 'Klauen (Buzzer):'));
                const r2 = el('div', 'row'); r2.style.justifyContent = 'center';
                const sel = document.createElement('select'); sel.className = 'tsel';
                sel.append(new Option('kein Team', '0'));
                for (const t of others) sel.append(new Option(t.name + (buzzWinner && buzzWinner.team_id === t.id ? ' 🔔' : ''), String(t.id)));
                sel.value = String(stealId);
                sel.addEventListener('change', () => { resolveStealTeam = Number(sel.value); renderQuestion(); });
                r2.append(sel,
                    choiceBtn(`✓ Klau +${half}`, 'btn', stealId && resolveSteal === 'right', () => { resolveSteal = 'right'; renderQuestion(); }),
                    choiceBtn('✗ kein Abzug', 'btn grey', stealId && resolveSteal === 'none', () => { resolveSteal = 'none'; renderQuestion(); }),
                );
                wrap.append(r2);
            }
            const skipRow = el('div', 'row'); skipRow.style.justifyContent = 'center';
            skipRow.append(makeBtn('Frage überspringen (keine Punkte)', 'btn grey', () => { resolveMain = 'none'; resolveSteal = 'none'; resolveStealTeam = 0; submitResolve(0); }));
            wrap.append(skipRow);
            const go = makeBtn('Auflösen', 'btn', () => submitResolve(stealId));
            go.disabled = resolveMain === null;
            const rGo = el('div', 'row'); rGo.style.justifyContent = 'center'; rGo.append(go);
            wrap.append(rGo);
            return wrap;
        }

        async function submitResolve(stealId) {
            const steal = stealId && stealId !== state.turnTeamId ? stealId : 0;
            const r = await api('resolve', { mode: resolveMain, steal_team_id: steal, steal_mode: steal ? resolveSteal : 'none' });
            if (!r.ok) alert(r.error);
            resolveMain = null; resolveSteal = 'none'; resolveStealTeam = null;
            broadcastRefresh();
            refresh();
        }

        async function playJoker() {
            if (!confirm('Joker spielen? Punkte für diese Frage verdoppeln sich.')) return;
            const r = await api('use_joker'); if (!r.ok) alert(r.error); broadcastRefresh(); refresh();
        }
        function canBuzz() {
            const wr = wrongTeams[qKey()];
            return viewAsPlayer() && !!state.active && state.active.revealed && !!state.active.buzzOpen && !buzzWinner && !!state.myTeamId && state.myTeamId !== state.turnTeamId && !(wr && wr.has(state.myTeamId));
        }
        function sendBuzz() {
            if (!canBuzz() || !room) return;
            const myTeam = state.teams.find(t => t.id === state.myTeamId);
            // Zeitstempel in Server-Zeit: entscheidet, wer zuerst gedrückt hat (nicht die Ankunft)
            const msg = { t: 'buzz', key: qKey(), id: myId, name: myName, team_id: state.myTeamId, team: myTeam ? myTeam.name : '', ts: Date.now() + serverOffset };
            room.localParticipant.publishData(new TextEncoder().encode(JSON.stringify(msg)), { reliable: true }).catch(() => {});
            onBuzz(msg);
        }
        // Sammelfenster: alle Buzzer innerhalb von 400 ms werden verglichen, der früheste Zeitstempel gewinnt
        function onBuzz(msg) {
            if (!state || msg.key !== qKey() || buzzWinner) return;
            if (msg.team_id === state.turnTeamId) return;
            if (!buzzBatch || buzzBatch.key !== msg.key) {
                buzzBatch = { key: msg.key, list: [] };
                setTimeout(finishBuzz, 400);
            }
            if (!buzzBatch.list.some(b => b.id === msg.id)) buzzBatch.list.push(msg);
        }
        function finishBuzz() {
            const batch = buzzBatch;
            buzzBatch = null;
            if (!batch || batch.key !== qKey() || buzzWinner || !batch.list.length) return;
            const first = batch.list.reduce((a, b) => ((b.ts ?? Infinity) < (a.ts ?? Infinity) ? b : a));
            buzzWinner = { id: first.id, name: first.name, team_id: first.team_id, team: first.team, key: first.key };
            // Wer buzzert, bekommt das Textfeld sofort und mit Fokus
            if (first.id === myId) answerFocus = true;
            startJudgeTimeout(first);
            renderQuestion();
        }

        // KI-Stimme (Test, nur Developer): kostenlos über die Browser-Stimme. Jeder Spieler spricht den Text lokal.
        function kiSprechen(text) {
            if (!text || !('speechSynthesis' in window)) return;
            const u = new SpeechSynthesisUtterance(text);
            u.lang = 'de-DE';
            const v = speechSynthesis.getVoices().find(x => /^de/i.test(x.lang));
            if (v) u.voice = v;
            speechSynthesis.cancel();
            speechSynthesis.speak(u);
        }
        function kiSayQuestion() {
            const a = state && state.active;
            if (!a || !a.question) return;
            kiSprechen(a.question);
            if (room) room.localParticipant.publishData(new TextEncoder().encode(JSON.stringify({ t: 'ki_say', text: a.question })), { reliable: true }).catch(() => {});
        }
        document.addEventListener('DOMContentLoaded', () => {
            const b = document.getElementById('kiSayBtn');
            if (b) b.addEventListener('click', kiSayQuestion);
        });

        // Datenempfang: Buzzer + Refresh-Signal
        function onData(payload) {
            try {
                const msg = JSON.parse(new TextDecoder().decode(payload));
                if (msg.t === 'buzz') onBuzz(msg);
                else if (msg.t === 'refresh') refresh();
                else if (msg.t === 'ki_say') kiSprechen(msg.text);
                else if (msg.t === 'ki_answer') { kiAnswer = { key: msg.key, text: msg.text }; if (state) renderQuestion(); }
                else if (msg.t === 'judge') { judgeSeen = Date.now(); }
                else if (msg.t === 'answer') { if (isHost && msg.key === qKey() && (msg.mode === 'main' || (buzzWinner && buzzWinner.id === msg.id))) kiRichten(msg); }
                else if (msg.t === 'buzz_wrong') {
                    markWrong(msg.key, msg.team_id);
                    if (buzzWinner && buzzWinner.id === msg.id) buzzWinner = null;
                    if (state) renderQuestion();
                }
                else if (msg.t === 'ki_result') { showJudgeBanner(msg); stinger(msg.richtig ? [523, 659, 784] : [330, 262]); refresh(); }
                else if (msg.t === 'ki_vote') onJudgeVote(msg);
                else if (msg.t === 'react') showReaction(msg.emoji, msg.text, msg.name);
            } catch (e) {}
        }

        document.addEventListener('keydown', (e) => {
            if (e.code !== 'Space' || e.repeat || !viewAsPlayer()) return;
            const tag = (e.target.tagName || '').toUpperCase();
            if (['INPUT','SELECT','TEXTAREA','BUTTON'].includes(tag)) return;
            e.preventDefault(); sendBuzz();
        });

        async function openQuestion(slot, base, cellElement) {
            if (!isHost && state && state.aiHost && !confirm(`Feld mit ${base} Punkten bestätigen? Danach moderiert die KI.`)) return;
            const r = await api('open_question', { slot, points: base });
            if (!r.ok) {
                if (r.code === 'noquestion' && cellElement) { cellElement.classList.add('error-missing'); cellElement.textContent = 'Keine Frage!'; }
                alert(r.error);
            }
            broadcastRefresh();
            refresh();
        }
        async function unplayField(slot, base) {
            if (!confirm(`Feld ${base} wieder freigeben? Die Frage kann dann erneut gespielt werden.`)) return;
            const r = await api('unplay', { slot, points: base }); if (!r.ok) alert(r.error); broadcastRefresh(); refresh();
        }
        async function revealQuestion() {
            const r = await api('reveal'); if (!r.ok) alert(r.error);
            broadcastRefresh();   // <-- WICHTIG: sagt allen anderen sofort "neu laden"
            refresh();
        }
        async function startTimer() { const r = await api('start_timer'); if (!r.ok) alert(r.error); broadcastRefresh(); refresh(); }
        async function cancelQuestion() { const r = await api('cancel_question'); if (!r.ok) alert(r.error); broadcastRefresh(); refresh(); }
        async function timerAction(action) { const r = await api(action); if (!r.ok) alert(r.error); broadcastRefresh(); refresh(); }
        async function hideQuestion() { const r = await api('hide'); if (!r.ok) alert(r.error); broadcastRefresh(); refresh(); }
        async function openBuzzer() { const r = await api('buzz_open'); if (!r.ok) alert(r.error); broadcastRefresh(); refresh(); }

        function openPicker(slot, entry) {
            pickerTitle.textContent = 'Kategorie für Spalte ' + (slot + 1) + ' · Board ' + state.round;
            pickerList.innerHTML = '';
            if (!state.categories || state.categories.length === 0) pickerList.innerHTML = '<p>Noch keine Kategorien vorhanden. Lege sie zuerst unter fragen.php an.</p>';
            for (const c of (state.categories || [])) {
                pickerList.append(makeBtn(c.name + (entry && entry.category_id === c.id ? ' (aktuell)' : ''), 'btn block', () => pick(slot, c.id, entry)));
            }
            picker.style.display = 'flex';
        }
        function closePicker() { picker.style.display = 'none'; }
        function pick(slot, catId, entry) {
            closePicker();
            if (entry && entry.category_id === catId) return;
            if (!entry) { setSlot(slot, catId, true); return; }
            pending = { slot, catId }; keepDialog.style.display = 'flex';
        }
        async function setSlot(slot, catId, keep) {
            const r = await api('set_slot', { slot, category_id: catId, keep_points: keep ? '1' : '0' });
            if (!r.ok) alert(r.error); broadcastRefresh(); refresh();
        }
        function finishPending(keep) { keepDialog.style.display = 'none'; if (pending) setSlot(pending.slot, pending.catId, keep); pending = null; }
        document.getElementById('pickerClose').addEventListener('click', closePicker);
        document.getElementById('keepYes').addEventListener('click', () => finishPending(true));
        document.getElementById('keepNo').addEventListener('click', () => finishPending(false));
        document.getElementById('keepCancel').addEventListener('click', () => { pending = null; keepDialog.style.display = 'none'; });

        function openHostMenu() { hostModal.style.display = 'flex'; hostSig = ''; maybeRenderHostMenu(); }
        function maybeRenderHostMenu() {
            if (!isHost || hostModal.style.display !== 'flex' || !state) return;
            const sig = JSON.stringify([state.teams, players.map(p => [p.discord_id, p.username, p.team_id])]);
            if (sig === hostSig) return;
            hostSig = sig; renderHostTeams(); renderHostPlayers(); renderHostScores();
        }
        function renderHostTeams() {
            hostTeams.innerHTML = '';
            for (const t of state.teams) {
                const row = el('div', 'prow');
                const left = el('span', ''); left.style.display = 'flex'; left.style.alignItems = 'center';
                const sw = el('span', 'swatch'); sw.style.background = t.color;
                left.append(sw, el('span', '', t.name));
                const del = makeBtn('Löschen', 'btn danger small', () => deleteTeam(t.id, t.name));
                del.disabled = state.teams.length <= 1;
                row.append(left, del); hostTeams.append(row);
            }
        }
        function renderHostPlayers() {
            hostPlayers.innerHTML = '';
            const others = players.filter(p => !p.is_host);
            if (others.length === 0) { hostPlayers.append(el('p', 'muted', 'Noch keine Mitspieler.')); return; }
            for (const p of others) {
                const row = el('div', 'prow');
                row.append(el('span', '', p.username));
                const sel = document.createElement('select'); sel.className = 'tsel';
                sel.append(new Option('Kein Team', '0'));
                for (const t of state.teams) sel.append(new Option(t.name, String(t.id)));
                sel.value = p.team_id ? String(p.team_id) : '0';
                sel.addEventListener('change', () => setTeam(p.discord_id, Number(sel.value)));
                row.append(sel); hostPlayers.append(row);
            }
        }
        function renderHostScores() {
            hostScores.innerHTML = '';
            const row = el('div', 'row'); row.style.alignItems = 'center';
            const sel = document.createElement('select'); sel.className = 'tsel';
            for (const t of state.teams) sel.append(new Option(`${t.name} (${t.points})`, String(t.id)));
            const amount = document.createElement('input');
            amount.type = 'number'; amount.min = '1'; amount.max = '2000'; amount.value = '100';
            amount.style.cssText = 'width:90px;padding:6px 8px;border-radius:8px;border:none;background:#3b2a6b;color:#fff;';
            const change = async (sign) => {
                const v = Math.max(1, Math.min(2000, parseInt(amount.value, 10) || 0));
                const r = await api('add_points', { team_id: sel.value, delta: sign * v });
                if (!r.ok) alert(r.error);
                hostSig = ''; broadcastRefresh(); refresh();
            };
            row.append(sel, amount, makeBtn('+ hinzufügen', 'btn small', () => change(1)), makeBtn('− abziehen', 'btn danger small', () => change(-1)));
            hostScores.append(row);
        }
        async function setTeam(discordId, teamId) {
            try {
                const res = await fetch('team.php', { method: 'POST', body: new URLSearchParams({ code: roomCode, discord_id: discordId, team_id: String(teamId) }) });
                if (!res.ok) { alert('Team konnte nicht geändert werden.'); return; }
            } catch (e) { alert('Netzwerkfehler.'); return; }
            const p = players.find(x => x.discord_id === discordId);
            if (p) { const t = state.teams.find(x => x.id === teamId); p.team_id = teamId || null; p.team_name = t ? t.name : null; p.team_color = t ? t.color : null; }
            lastCamSig = ''; drawCams(); hostSig = ''; maybeRenderHostMenu(); broadcastRefresh();
        }
        async function deleteTeam(teamId, name) {
            if (!confirm(`Team "${name}" löschen? Seine Mitglieder landen ohne Team.`)) return;
            const r = await api('delete_team', { team_id: teamId }); if (!r.ok) alert(r.error); hostSig = ''; broadcastRefresh(); refresh();
        }
        if (isHost) {
            document.getElementById('hostBtn').addEventListener('click', openHostMenu);
            document.getElementById('hostClose').addEventListener('click', () => { hostModal.style.display = 'none'; });
            document.getElementById('podiumBtn').addEventListener('click', () => {
                hostModal.style.display = 'none';
                document.dispatchEvent(new CustomEvent('kk:podium'));
            });
            document.getElementById('addTeamForm').addEventListener('submit', async (e) => {
                e.preventDefault();
                const name = document.getElementById('newTeamName').value.trim();
                const color = document.getElementById('newTeamColor').value;
                const r = await api('add_team', { name, color });
                if (!r.ok) alert(r.error); else document.getElementById('newTeamName').value = '';
                hostSig = ''; broadcastRefresh(); refresh();
            });
            document.getElementById('resetBtn').addEventListener('click', async () => {
                if (!confirm('Punkte aller Teams auf 0 setzen?')) return;
                await api('reset_scores'); hostSig = ''; broadcastRefresh(); refresh();
            });
            document.getElementById('roundSel').addEventListener('change', async (e) => {
                const r = await api('set_round', { round: e.target.value });
                if (!r.ok) alert(r.error); broadcastRefresh(); refresh();
            });
        }

        // ============================================================
        // SONG FÜR ALLE TEILEN (Host teilt Tab-/System-Audio via LiveKit)
        // ============================================================
        let shareAudioTrack = null;
        let shareAudioPub   = null;
        let shareDisplayStream = null;

        // Ereignisse vom Song-Teilen in eine Textdatei auf dem Server schreiben (statt Meldungen)
        function logShare(msg) {
            try {
                const body = new URLSearchParams({ msg: String(msg), code: roomCode, ua: navigator.userAgent });
                // sendBeacon kommt auch dann noch durch, wenn die Seite gerade verlassen oder neu geladen wird
                if (navigator.sendBeacon) navigator.sendBeacon('/modes/punkte/log_share.php', body);
                else fetch('/modes/punkte/log_share.php', { method: 'POST', cache: 'no-store', body });
            } catch (e) {}
        }
        logShare('Seite geladen');
        window.addEventListener('pagehide', () => logShare('Seite wird verlassen oder neu geladen'));

        if (isHost && shareAudioBtn) {
            shareAudioBtn.addEventListener('click', async () => {
                if (!room) { logShare('Nicht mit LiveKit verbunden'); return; }

                if (shareAudioTrack) {
                    logShare('Freigabe manuell beendet (Button gedrückt)');
                    try { await room.localParticipant.unpublishTrack(shareAudioTrack); } catch (e) {}
                    try { shareAudioTrack.stop(); } catch (e) {}
                    if (shareDisplayStream) shareDisplayStream.getTracks().forEach(t => t.stop());
                    shareAudioTrack = null; shareAudioPub = null; shareDisplayStream = null;
                    shareAudioBtn.textContent = '🔊 Song für alle teilen';
                    shareAudioBtn.classList.remove('active');
                    return;
                }

                try {
                    const srcSel = document.getElementById('shareSrc');
                    const deviceId = srcSel ? srcSel.value : '';
                    let stream;
                    if (deviceId) {
                        // Ausgewähltes Audiogerät (z. B. virtueller Kabel-Ausgang) direkt übertragen
                        stream = await navigator.mediaDevices.getUserMedia({
                            audio: { deviceId: { exact: deviceId }, echoCancellation: false, noiseSuppression: false, autoGainControl: false },
                            video: false,
                        });
                    } else {
                        stream = await navigator.mediaDevices.getDisplayMedia({
                            video: true,
                            audio: { echoCancellation: false, noiseSuppression: false, autoGainControl: false },
                        });
                    }
                    const audioTrack = stream.getAudioTracks()[0];
                    if (!audioTrack) {
                        // Kein Ton-Check mehr: Firefox fragt die Freigabe erst nach dem Start, daher nichts abbrechen
                        return;
                    }
                    // Video-Spur nicht stoppen: in Firefox beendet das die ganze Freigabe und damit auch den Ton
                    shareDisplayStream = stream;
                    shareAudioTrack = audioTrack;
                    // Mikrofon aus, sonst nimmt es den Song von den Lautsprechern auf und die Runde hört ihn doppelt
                    if (room.localParticipant.isMicrophoneEnabled) {
                        await room.localParticipant.setMicrophoneEnabled(false).catch(() => {});
                        rememberFlag('kr_mic', false);
                        syncButtons();
                    }
                    shareAudioPub = await room.localParticipant.publishTrack(audioTrack, {
                        name: 'shared-audio', source: LK.Track.Source.Unknown,
                    });
                    logShare('Freigabe gestartet, Spur: ' + audioTrack.label);
                    shareAudioBtn.textContent = '⏹ Song-Teilen beenden';
                    shareAudioBtn.classList.add('active');

                    const vTrack = stream.getVideoTracks()[0];
                    if (vTrack) vTrack.addEventListener('ended', () => logShare('Video-Spur beendet (Firefox-Freigabe gestoppt?)'));
                    audioTrack.addEventListener('mute', () => logShare('Ton-Spur stumm geschaltet'));
                    audioTrack.addEventListener('ended', async () => {
                        logShare('Ton-Spur beendet, readyState=' + audioTrack.readyState + ', Video=' + (vTrack ? vTrack.readyState : 'keine'));
                        try { await room.localParticipant.unpublishTrack(audioTrack); } catch (e) {}
                        shareAudioTrack = null; shareAudioPub = null;
                        if (shareDisplayStream) shareDisplayStream.getTracks().forEach(t => t.stop());
                        shareDisplayStream = null;
                        shareAudioBtn.textContent = '🔊 Song für alle teilen';
                        shareAudioBtn.classList.remove('active');
                    });
                } catch (err) {
                    logShare('Abbruch: ' + err.name + ' ' + err.message);
                }
            });
        }

        // ============================================================
        // LIVEKIT
        // ============================================================
        let room = null;
        function setStatus(text) { lkStatus.textContent = text; }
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

        const videoCache = new Map();
        function dropVideo(id, art = null) {
            for (const key of [...videoCache.keys()]) {
                const [vid, vart] = key.split('|');
                if (vid !== id) continue;
                if (art && vart !== art) continue;
                const c = videoCache.get(key);
                c.track.detach(c.el);
                videoCache.delete(key);
            }
        }
        function videoFor(id, track, mirror, art) {
            const key = id + '|' + art;
            if (!track) { dropVideo(id, art); return null; }
            const c = videoCache.get(key);
            if (c && c.sid === track.sid) { c.el.style.transform = mirror ? 'scaleX(-1)' : ''; return c.el; }
            dropVideo(id, art);
            const v = track.attach();
            v.playsInline = true; v.muted = true;
            v.style.width = '100%'; v.style.height = '100%'; v.style.objectFit = 'cover';
            v.style.transform = mirror ? 'scaleX(-1)' : '';
            videoCache.set(key, { sid: track.sid, el: v, track });
            return v;
        }
        async function restoreMedia() {
            if (wasFlagOn('kr_cam')) {
                logShare('Kamera wird beim Laden eingeschaltet');
                await room.localParticipant.setCameraEnabled(true).catch(e => logShare('Kamera-Fehler: ' + (e && e.name) + ' ' + (e && e.message)));
            }
            if (wasFlagOn('kr_mic')) {
                logShare('Mikrofon wird beim Laden eingeschaltet');
                await room.localParticipant.setMicrophoneEnabled(true).catch(e => logShare('Mikrofon-Fehler: ' + (e && e.name) + ' ' + (e && e.message)));
            }
        }
        async function connectLiveKit() {
            if (!LK) { setStatus('LiveKit konnte nicht geladen werden.'); return; }
            if (room) { room.disconnect(); room = null; }
            setStatus('verbinde …');
            try {
                const res = await fetch('/api/livekit_token.php?code=' + encodeURIComponent(roomCode), { cache: 'no-store' });
                const data = await res.json();
                if (!res.ok || !data.token) throw new Error(data.error || 'kein Zugang');

                room = new LK.Room({
                    adaptiveStream: true, dynacast: true,
                    videoCaptureDefaults: {
                        resolution: IS_MOBILE ? { width: 320, height: 240, frameRate: 15 } : { width: 480, height: 360, frameRate: 20 },
                    },
                });
                const E = LK.RoomEvent;
                for (const ev of [E.ParticipantConnected, E.ParticipantDisconnected, E.TrackMuted, E.TrackUnmuted, E.LocalTrackPublished, E.LocalTrackUnpublished]) {
                    room.on(ev, () => drawCams());
                }
                room.on(E.TrackSubscribed, (track, pub, participant) => {
                    if (track.kind === 'audio') {
                        const a = track.attach(); a.style.display = 'none';
                        document.body.append(a);
                        audioEls.set(participant.identity, a);
                        applyAudio();
                    }
                    drawCams();
                });
                room.on(E.TrackUnsubscribed, (track, pub, participant) => {
                    if (track.kind === 'audio') audioEls.delete(participant.identity);
                    track.detach().forEach(a => a.remove());
                    drawCams();
                });
                room.on(E.DataReceived, onData);
                room.on(E.ActiveSpeakersChanged, (sp) => { speakingSet = new Set(sp.map(s => s.identity)); paintSpeaking(); });
                room.on(E.Reconnecting, () => setStatus('Verbindung wird wiederhergestellt …'));
                room.on(E.Reconnected, () => { setStatus(''); drawCams(); });
                room.on(E.Disconnected, (reason) => { logShare('LiveKit getrennt, Grund: ' + reason); setStatus('getrennt, bitte Seite neu laden'); });

                await room.connect(data.url, data.token);
                setStatus('');
                await restoreMedia();
                drawCams();
            } catch (e) {
                setStatus('Verbindung fehlgeschlagen: ' + e.message);
                setTimeout(connectLiveKit, 6000);
            }
        }

        function syncButtons() {
            const lp = room ? room.localParticipant : null;
            const camOn = !!(lp && lp.isCameraEnabled);
            const micOn = !!(lp && lp.isMicrophoneEnabled);
            camBtn.textContent = camOn ? 'Kamera aus' : 'Kamera an';
            camBtn.classList.toggle('active', camOn);
            micBtn.textContent = micOn ? '🎤 Stumm schalten' : '🔇 Mikrofon an';
            micBtn.classList.toggle('active', micOn);
        }
        camBtn.addEventListener('click', async () => {
            if (!room) return;
            try {
                const on = room.localParticipant.isCameraEnabled;
                await room.localParticipant.setCameraEnabled(!on);
                rememberFlag('kr_cam', !on);
            } catch (e) { alert('Kamera konnte nicht gestartet werden: ' + e.message); }
            drawCams();
        });
        micBtn.addEventListener('click', async () => {
            if (!room) return;
            try {
                const on = room.localParticipant.isMicrophoneEnabled;
                await room.localParticipant.setMicrophoneEnabled(!on);
                rememberFlag('kr_mic', !on);
            } catch (e) { alert('Mikrofon konnte nicht gestartet werden: ' + e.message); }
            drawCams();
        });
        document.addEventListener('click', () => { if (room) room.startAudio().catch(() => {}); });

        function buildCard(p, zoomed = false) {
            const m = mediaFor(p.discord_id);
            const isMe = p.discord_id === myId;
            const team = p.team_id ? state.teams.find(t => t.id === p.team_id) : null;
            const color = p.is_host ? '#f5b400' : (team ? team.color : '#777');
            const card = el('div', 'pcard' + (speakingSet.has(p.discord_id) ? ' speaking' : ''));
            card.dataset.team = p.team_id || '';
            card.dataset.id = p.discord_id;
            card.style.borderColor = color;
            if (!zoomed) card.addEventListener('click', () => openZoom(p.discord_id));
            const cam = el('div', 'pcam');
            const video = videoFor(p.discord_id, m.track, isMe, zoomed ? 'gross' : 'kachel');
            if (video) cam.append(video);
            else {
                const img = el('img', 'pph'); img.src = p.avatar_url; img.alt = '';
                cam.append(img);
            }
            card.append(cam);
            if (team) { const score = el('div', 'pscore', String(team.points)); score.style.background = color; card.append(score); }
            else if (p.is_host) card.append(el('div', 'pscore pscoreHost', '👑 Host'));
            if (m.micOn) card.append(el('div', 'pmic', '🎤'));
            card.append(el('div', 'pstate ' + (video ? 'on' : 'off'), video ? '' : '✕'));
            const pill = el('div', 'pname'); pill.style.background = color;
            const avwrap = el('span', 'pavwrap');
            const av = el('img', 'pav'); av.src = p.avatar_url; av.alt = '';
            avwrap.append(av);
            if (p.decoration_url) { const d = el('img', 'pdeco'); d.src = p.decoration_url; d.alt = ''; avwrap.append(d); }
            pill.append(avwrap, el('span', 'pnametext', (p.premium ? '💎 ' : '') + p.username));
            card.append(pill);
            if (zoomed && !isMe) {
                const row = el('div', 'pvol');
                row.style.cssText = 'margin-top:10px;display:flex;align-items:center;gap:8px;justify-content:center;font-size:14px;';
                row.append(el('span', '', '🔈'));
                const slider = document.createElement('input');
                slider.type = 'range'; slider.min = '0'; slider.max = '1'; slider.step = '0.05';
                slider.value = String(prefVol[p.discord_id] ?? 1);
                slider.style.width = '60%';
                slider.addEventListener('click', (e) => e.stopPropagation());
                slider.addEventListener('input', () => {
                    prefVol[p.discord_id] = parseFloat(slider.value);
                    try { localStorage.setItem('kr_vol', JSON.stringify(prefVol)); } catch (e) {}
                    applyAudio();
                });
                row.append(slider);
                card.append(row);
            }
            return card;
        }

        let speakingSet = new Set();
        const audioEls = new Map();
        let fullMute = false;
        let hostHearAll = false;
        let prefVol = {};
        try { prefVol = JSON.parse(localStorage.getItem('kr_vol') || '{}'); } catch (e) { prefVol = {}; }

        function teamOf(id) {
            const p = players.find(x => x.discord_id === id);
            return p && p.team_id ? p.team_id : 0;
        }
        function canHear(id) {
            if (fullMute) return false;
            const a = state && state.active;
            if (!a) return true;
            const host = players.find(p => p.is_host);
            if (host && id === host.discord_id) return true;
            if (isHost) {
                if (hostHearAll) return true;
                const b = buzzWinner ? buzzWinner.team_id : 0;
                return teamOf(id) === state.turnTeamId || (!!b && teamOf(id) === b);
            }
            return !!state.myTeamId && teamOf(id) === state.myTeamId;
        }
        function applyAudio() {
            for (const [id, a] of audioEls) {
                const pref = prefVol[id] ?? 1;
                a.volume = canHear(id) ? pref : 0;
            }
            if (fullBtn) {
                fullBtn.textContent = fullMute ? '🔊 Ton an' : 'Full Mute';
                fullBtn.classList.toggle('active', fullMute);
            }
        }
        fullBtn.addEventListener('click', async () => {
            fullMute = !fullMute;
            if (fullMute && room && room.localParticipant.isMicrophoneEnabled) {
                await room.localParticipant.setMicrophoneEnabled(false).catch(() => {});
            }
            applyAudio(); drawCams();
        });

        function drawCams() {
            syncButtons();
            applyAudio();
            if (!state) return;
            const sig = JSON.stringify([
                state.teams.map(t => [t.id, t.name, t.color, t.points]),
                players.map(p => {
                    const m = mediaFor(p.discord_id);
                    return [p.discord_id, p.username, p.avatar_url, p.team_id, p.is_host, p.premium, p.decoration_url, m.track ? m.track.sid : '', m.micOn];
                }),
            ]);
            if (sig === lastCamSig) return;
            lastCamSig = sig;

            for (const key of [...videoCache.keys()]) {
                const id = key.split('|')[0];
                if (!mediaFor(id).track) dropVideo(id);
            }
            const teamIndex = (id) => { const i = state.teams.findIndex(t => t.id === id); return i < 0 ? 999 : i; };
            const order = [];
            const host = players.find(p => p.is_host);
            if (host) order.push(host);
            const rest = players.filter(p => !p.is_host).sort((a, b) => teamIndex(a.team_id) - teamIndex(b.team_id));
            order.push(...rest);

            arena.innerHTML = '';
            for (const p of order) arena.append(buildCard(p));
            drawZoom();
            paintSpeaking();
        }
        function paintSpeaking() {
            document.querySelectorAll('.pcard[data-id]').forEach(c => {
                c.classList.toggle('speaking', speakingSet.has(c.dataset.id));
            });
        }
        function openZoom(id) { zoomId = id; zoom.style.display = 'flex'; drawZoom(); }
        function closeZoom() {
            if (zoomId) dropVideo(zoomId, 'gross');
            zoomId = null; zoom.style.display = 'none'; zoomBox.innerHTML = '';
        }
        function drawZoom() {
            if (!zoomId) return;
            const p = players.find(x => x.discord_id === zoomId);
            if (!p) { closeZoom(); return; }
            zoomBox.innerHTML = '';
            zoomBox.append(buildCard(p, true));
        }
        document.getElementById('zoomClose').addEventListener('click', closeZoom);
        zoom.addEventListener('click', (e) => { if (e.target === zoom) closeZoom(); });

        // Start
        refresh();
        refreshPlayers();
        connectLiveKit();

        // ---- Polling-Fallback: alle 1,5 s aktualisieren ----
        // Nötig, falls ein Spieler kurz die LiveKit-Verbindung verliert.
        // Günstig, weil die API-Antwort klein ist.
        setInterval(refresh, 1500);
    </script>
    <script src="/js/effects.js"></script>
    <script>
    (function () {
        const CUR = 'points';
        const PAGES = { points: '/modes/punkte/board.php', hearts: '/modes/herzen/herzen.php', dumm_drauf: '/modes/hau_drauf/dumm_drauf.php', eingestuhlt: '/modes/eingestuhlt/eingestuhlt.php' };
        const code = new URLSearchParams(location.search).get('code') || '';
        async function checkMode() {
            try {
                const res = await fetch('/api/room_mode.php?code=' + encodeURIComponent(code), { cache: 'no-store' });
                if (res.ok) {
                    const j = await res.json();
                    if (j.mode && j.mode !== CUR && PAGES[j.mode]) {
                        location.href = PAGES[j.mode] + '?code=' + encodeURIComponent(code);
                        return;
                    }
                }
            } catch (e) {}
            setTimeout(checkMode, 2000);
        }
        checkMode();
    })();
    </script>
<script src="/js/bigtext.js"></script>
<?php require_once dirname(__DIR__, 2) . '/dev_panel_lib.php'; echo dev_panel(strtoupper($_GET['code'] ?? ''), $_SERVER['REQUEST_URI'] ?? '/'); ?>
</body>
</html>
<!-- Version 8.43 -->