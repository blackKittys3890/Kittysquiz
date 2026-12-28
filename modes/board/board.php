<?php require_once __DIR__ . '/board_setup.php'; require_once __DIR__ . '/../../i18n.php'; require_once __DIR__ . '/../../prefs_lib.php'; // Version 8.52 ?>
<!DOCTYPE html>
<html lang="<?= kr_lang() ?>">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(t('board.titel', ['code' => $code])) ?> – <?= APP_NAME ?></title>
    <link rel="stylesheet" href="/css/board.css?v=4">
    <link rel="stylesheet" href="/css/theme.css?v=1">
<?php echo prefs_script_tag(); ?>
</head>
<body>
<?php if ($isHost && dev_mode_on()): ?>
<button id="aiHostBtn" type="button" style="position:fixed;left:10px;bottom:10px;z-index:9999;padding:8px 12px;border-radius:8px;border:0;background:#6d28d9;color:#fff;font-weight:bold;cursor:pointer">🤖 KI-Moderation: aus</button>
<select id="hostTeamSel" style="position:fixed;left:250px;bottom:10px;z-index:9999;padding:8px;border-radius:8px;font-weight:bold"></select>
<?php endif; ?>
<img id="aiHostPic" src="/img/ai-host.png" alt="KI-Moderation" style="display:none;position:fixed;right:12px;top:12px;width:96px;height:96px;z-index:9998;border-radius:14px;box-shadow:0 4px 14px rgba(0,0,0,.5)">
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>

    <div class="topbar" style="margin-top: 88px;">
        <?php if ($isHost): ?>
            <button class="btn grey" id="undoBtn" type="button" style="display:none">↶ <?= htmlspecialchars(t('board.rueckgaengig')) ?></button>
            <select id="roundSel" class="btn" <?= $currentMode === 'schnellmodus' ? 'style="display:none"' : '' ?>>
                <option value="1">Board 1</option>
                <option value="2"><?= htmlspecialchars(t('board.board2')) ?></option>
            </select>
        <?php endif; ?>
    </div>

    <h1><?= htmlspecialchars(t('board.raum_titel')) ?> <span id="roomCodeTxt" data-code="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?></span></h1>
    <?php if ($isGuest): ?>
        <div class="card small" id="gastHinweis"><strong>🎓 <?= htmlspecialchars(t('board.gast')) ?></strong></div>
    <?php endif; ?>
    <?php if ($isHost && $gastLink !== ''): ?>
        <div class="card small joinBox" id="joinBox">
            <button type="button" class="btn" id="qrToggle" aria-expanded="false" aria-controls="joinQrWrap"><?= htmlspecialchars(t('board.qr_zeigen')) ?></button>
            <div id="joinQrWrap" hidden>
                <div id="joinQr" style="max-width:220px;background:#fff;padding:8px;border-radius:8px"></div>
                <p><?= htmlspecialchars(t('board.qr_text')) ?></p>
            </div>
            <label><input type="checkbox" id="hideCodeOn"> <?= htmlspecialchars(t('board.code_verbergen')) ?></label>
        </div>
    <?php endif; ?>

    <div class="turnBar" id="turnBar"></div>
    <div class="question" id="questionOverlay">
        <div class="qbox">
            <div class="qCategory" id="qCategory"></div>
            <div class="qText" id="qText"></div>
            <?php if ($isHost && dev_mode_on()): ?>
            <button id="kiSayBtn" type="button" style="margin-top:12px;padding:8px 14px;border-radius:8px;border:0;background:#15803d;color:#fff;font-weight:bold;cursor:pointer;pointer-events:auto">🔊 Frage vorlesen (Test)</button>
            <?php endif; ?>
            <img id="qImage" class="qImage" style="display:none" alt="<?= htmlspecialchars(t('board.frage_bild')) ?>" onclick="openImageZoom(this.src)">
            <div class="qPreview" id="qPreview" style="display:none"><?= htmlspecialchars(t('board.vorschau')) ?></div>
            <div class="qAnswer" id="qAnswer" style="display:none"></div>
            <div class="qButtons" id="qButtons" style="display:none"></div>
            <div class="qWait" id="qWait"><?= htmlspecialchars(t('board.warte')) ?></div>
        </div>
    </div>
    <div class="boardInfo" id="boardInfo"></div>

    <div class="boardWrap"><div class="board" id="board"></div></div>

    <div class="camBar">
        <button class="btn camBtn" id="camBtn" type="button"><?= htmlspecialchars(t('board.kamera')) ?></button>
        <button class="btn camBtn" id="micBtn" type="button"><?= htmlspecialchars(t('board.mikro')) ?></button>
        <button class="btn camBtn" id="fullBtn" type="button">Full Mute</button>
        <button class="btn camBtn" id="shareAudioBtn" type="button" style="display:none">🔊 <?= htmlspecialchars(t('board.song_teilen')) ?></button>
        <select id="shareSrc" title="<?= htmlspecialchars(t('board.audioquelle')) ?>" style="display:none;max-width:260px;padding:6px;border-radius:8px;background:#3b2a6b;color:#fff;border:none;">
            <option value=""><?= htmlspecialchars(t('board.tab_audio')) ?></option>
        </select>
        <span class="lkStatus" id="lkStatus"></span>
    </div>

    <div class="arena" id="arena"></div>

    <div class="zoom" id="zoom">
        <div class="zoomBox" id="zoomBox"></div>
        <button class="btn grey" id="zoomClose" type="button">✕ <?= htmlspecialchars(t('board.schliessen')) ?></button>
    </div>

    <div class="image-zoom" id="imageZoom" onclick="closeImageZoom()">
        <img id="imageZoomSrc" src="" alt="<?= htmlspecialchars(t('board.grossansicht')) ?>">
    </div>

    <div class="modal" id="hostModal">
        <div class="box">
            <h3><?= htmlspecialchars(t('board.teams_titel')) ?></h3>
            <div class="section">
                <strong><?= htmlspecialchars(t('board.teams')) ?></strong>
                <div id="hostTeams"></div>
                <form class="addTeam" id="addTeamForm">
                    <input type="text" id="newTeamName" maxlength="40" placeholder="<?= htmlspecialchars(t('board.teamname')) ?>" required>
                    <input type="color" id="newTeamColor" value="#22c55e">
                    <button class="btn small" type="submit"><?= htmlspecialchars(t('board.team_add')) ?></button>
                </form>
            </div>
            <div class="section">
                <strong><?= htmlspecialchars(t('board.spieler_zuordnen')) ?></strong>
                <div id="hostPlayers"></div>
            </div>
            <div class="section">
                <strong><?= htmlspecialchars(t('board.punkte_korrigieren')) ?></strong>
                <div id="hostScores"></div>
                <div class="row"><button class="btn danger small" id="resetBtn" type="button"><?= htmlspecialchars(t('board.punkte_reset')) ?></button></div>
                <div class="row"><button class="btn small" id="podiumBtn" type="button">🏆 <?= htmlspecialchars(t('board.podium')) ?></button></div>
            </div>
            <button class="btn block grey" id="hostClose" type="button"><?= htmlspecialchars(t('board.schliessen')) ?></button>
        </div>
    </div>

    <div class="modal" id="picker">
        <div class="box">
            <h3 id="pickerTitle"></h3>
            <div id="pickerList"></div>
            <button class="btn block grey" id="pickerClose" type="button"><?= htmlspecialchars(t('board.abbrechen')) ?></button>
        </div>
    </div>

    <div class="modal" id="keepDialog">
        <div class="box">
            <h3><?= htmlspecialchars(t('board.keep_titel')) ?></h3>
            <p><?= htmlspecialchars(t('board.keep_text')) ?></p>
            <button class="btn block" id="keepYes" type="button"><?= htmlspecialchars(t('board.keep_ja')) ?></button>
            <button class="btn block danger" id="keepNo" type="button"><?= htmlspecialchars(t('board.keep_nein')) ?></button>
            <button class="btn block grey" id="keepCancel" type="button"><?= htmlspecialchars(t('board.abbrechen')) ?></button>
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
<script src="/js/board.js?v=4"></script>
    <script src="/js/effects.js"></script>
    <script>
    (function () {
        const CUR = 'points';
        const PAGES = { points: '/modes/board/board.php', hearts: '/modes/herzen/herzen.php', last_man_standing: '/modes/last_man_standing/lms.php', dumm_drauf: '/modes/dumm_drauf/dumm_drauf.php', eingestuhlt: '/modes/eingestuhlt/eingestuhlt.php', werwolf: '/modes/werwolf/werwolf.php', stadt_land_fluss: '/modes/stadt_land_fluss/slf.php', montagsmaler: '/modes/montagsmaler/mm.php', wuerde_eher: '/modes/wuerde_eher/wuerde_eher.php', zwei_wahrheiten: '/modes/zwei_wahrheiten/zwl.php', aktivitaet: '/modes/aktivitaet/raum.php', higher_lower: '/modes/higher_lower/raum.php' };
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
<script src="/js/bigtext.js"></script>
<?php require_once dirname(__DIR__, 2) . '/dev_panel_lib.php'; echo dev_panel(strtoupper($_GET['code'] ?? ''), $_SERVER['REQUEST_URI'] ?? '/'); ?>
<?php require_once dirname(__DIR__) . '/mode_redirect.php'; echo mode_redirect_script('points'); ?>
</body>
</html>
<!-- Version 8.47 -->