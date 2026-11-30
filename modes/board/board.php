<?php
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// Version 8.46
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
        elseif ($newMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . $code); exit; }
        else { header('Location: /modes/board/board.php?code=' . $code); exit; }
    }
}

if ($currentMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . urlencode($code)); exit; }
elseif ($currentMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . urlencode($code)); exit; }
elseif ($currentMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . urlencode($code)); exit; }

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
    <link rel="stylesheet" href="/css/board.css?v=1">
    <link rel="stylesheet" href="/css/theme.css?v=1">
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
        const DEV_JUDGE = <?= json_encode(dev_mode_on() && $isHost) ?>;
        const IS_TEST = <?= json_encode(!empty($user['test'])) ?>;
const GAST_LINK = <?= json_encode($gastLink) ?>;
</script>
<script src="/js/board.js?v=1"></script>
    <script src="/js/effects.js"></script>
    <script>
    (function () {
        const CUR = 'points';
        const PAGES = { points: '/modes/board/board.php', hearts: '/modes/herzen/herzen.php', dumm_drauf: '/modes/dumm_drauf/dumm_drauf.php', eingestuhlt: '/modes/eingestuhlt/eingestuhlt.php' };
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