<?php
// Version 3.4
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

$code = strtoupper($_GET['code'] ?? $_POST['code'] ?? '');
$stmt = db()->prepare('SELECT id, code, host_id, mode FROM kr_rooms WHERE code = ?');
$stmt->execute([$code]);
$room = $stmt->fetch();
if (!$room) die('Raum nicht gefunden. <a href="/lobby.php">Zurück</a>');

$isHost = $room['host_id'] === $user['id'];
$roomId = (int)$room['id'];
$currentMode = $room['mode'] ?? 'points';

// --- MODUS WECHSELN (Muss VOR der Weiterleitung stehen!) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = $_POST['switch_mode'];
    if ($isHost && in_array($newMode, ['points', 'hearts', 'eingestuhlt', 'dumm_drauf'], true) && mode_selectable($newMode)) {
        db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?')->execute([$newMode, $code]);
        if ($newMode === 'points') { header('Location: /modes/board/board.php?code=' . $code); exit; }
        elseif ($newMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . $code); exit; }
        elseif ($newMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . $code); exit; }
        else { header('Location: /modes/herzen/herzen.php?code=' . $code); exit; }
    }
}

if ($currentMode !== 'hearts') {
    if ($currentMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . urlencode($code)); exit; }
    elseif ($currentMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . urlencode($code)); exit; }
    else { header('Location: /modes/board/board.php?code=' . urlencode($code)); exit; }
}

db()->prepare('
    INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()
')->execute([$roomId, $user['id'], $user['name'] ?? $user['username'], $user['avatar']]);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Der Dümmste Fliegt – <?= htmlspecialchars($code) ?></title>
    <style>
        body { font-family: system-ui, sans-serif; background: #1f1438; color: #f5f0ff; margin: 0; padding: 20px; }
        h1 { margin: 10px 0; }
        .panel { background: rgba(255,255,255,.06); border-radius: 14px; padding: 20px; margin-bottom: 20px; }
        .btn { padding: 10px 16px; border-radius: 8px; border: none; background: #7b2ff7; color: #fff; font-weight: bold; cursor: pointer; }
        .btn:hover { filter: brightness(1.1); }
        .btn.grey { background: #444; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px; }
        .pcard { background: #2a1e4a; border-radius: 12px; padding: 15px; text-align: center; border: 2px solid #555; }
        .pcard.current { border-color: #ffd23f; box-shadow: 0 0 15px rgba(255, 210, 63, 0.4); }
        .pcard.out { opacity: 0.4; filter: grayscale(1); }
        .pav { width: 80px; height: 80px; border-radius: 50%; background: #111; margin: 0 auto 10px; display: block; }
        .hearts { font-size: 24px; letter-spacing: 2px; margin: 10px 0; }
        .heart-on { color: #ff3b5c; }
        .heart-off { color: #444; }
        .ctrl { display: flex; justify-content: center; flex-wrap: wrap; gap: 10px; margin: 12px 0; }
        .ctrl .btn { margin: 0; }
        .players { display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; margin-top: 10px; }
        .pl { text-align: center; font-size: 15px; transition: opacity .3s, filter .3s; }
        .pl img, .pl .tile { width: 150px; height: 112px; object-fit: cover; border-radius: 14px; border: 3px solid #9ff0ff; background: #000; display: block; margin: 0 auto 4px; }
        .pl img { object-fit: contain; background: #222; }
        .pl.me img, .pl.me .tile { border-color: #ffd23f; }
        .pl.current img, .pl.current .tile { border-color: #ffd23f; box-shadow: 0 0 15px rgba(255,210,63,.5); }
        .pl.out { opacity: .4; filter: grayscale(1); }
        .pl .name { font-weight: bold; }
        .pl .hearts { font-size: 18px; letter-spacing: 2px; margin: 2px 0 0; }
        .q-box { text-align: center; margin: 20px 0; padding: 20px; background: rgba(0,0,0,0.3); border-radius: 12px; }
        .q-text { font-size: 24px; font-weight: bold; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>

    <h1 style="margin-top: 88px;">Der Dümmste Fliegt – Raum <?= htmlspecialchars($code) ?></h1>

    <div class="panel">
        <div id="questionBox" class="q-box" style="display:none;">
            <div class="q-text" id="qText"></div>
        </div>
        <?php if ($isHost): ?>
            <div style="margin-top: 15px;">
                <button class="btn" id="startBtn" onclick="api('start_hearts')">Spiel starten</button>
                <button class="btn grey" onclick="api('next_hearts')">Nächste Frage</button>
            </div>
        <?php endif; ?>
    </div>

    <div class="ctrl">
        <button class="btn" id="camBtn" type="button">📷 Kamera an</button>
        <button class="btn" id="micBtn" type="button">🎤 Mikro an</button>
    </div>

    <div class="players" id="players"></div>

    <script src="/js/kr-cams.js"></script>

    <script>
        const code = <?= json_encode($code) ?>;
        const isHost = <?= json_encode($isHost) ?>;
        const myId = <?= json_encode((string)$user['id']) ?>;
        const IS_TEST = <?= json_encode(!empty($user['test'])) ?>;
        const kiAsked = {};
        let kiShown = null;

        // KI-Testspieler: wenn das Testkonto an der Reihe ist, beantwortet die KI die Frage (einmal pro Frage)
        async function kiHearts(s) {
            if (!s || s.phase !== 'asking' || !s.question) return;
            // Host: eigene Testkonten im Raum spielen mit (Developer-Modus); Testkonto selbst: nur sich selbst
            const players = isHost ? (window.DEV_TESTS || []) : (IS_TEST ? [null] : []);
            for (const who of players) {
                const key = s.question + '|' + (who || 'self');
                if (kiAsked[key]) continue;
                kiAsked[key] = true;
                setTimeout(async () => {
                    try {
                        const q = who ? '?as=' + encodeURIComponent(who) : '';
                        await fetch('/modes/herzen/ki_testspieler.php' + q, { method: 'POST', body: new URLSearchParams({ code }), cache: 'no-store' });
                    } catch (e) {}
                }, 2000 + Math.random() * 3000);
            }
        }
        // Host sieht die KI-Antwort zur aktuellen Frage (nur für den Host, nicht im Overlay)
        async function kiShowForHost() {
            if (!isHost) return;
            try {
                const r = await fetch('/modes/herzen/ki_testspieler.php?show=1&code=' + encodeURIComponent(code), { cache: 'no-store' });
                const j = await r.json();
                kiShown = j.ok ? j.answer : null;
            } catch (e) { kiShown = null; }
        }

        async function api(action) {
            if (!isHost) return;
            const body = new URLSearchParams({ code, action });
            await fetch('/modes/board/board_api.php', { method: 'POST', body });
            load();
        }

        async function load() {
            try {
                const res = await fetch('overlay_herzen_api.php?code=' + encodeURIComponent(code));
                if (res.ok) {
                    const s = await res.json();
                    draw(s);
                }
            } catch (e) {}
            setTimeout(load, 2000);
        }

        let S = null;
        let lastPl = '';

        function el(tag, cls, text) {
            const e = document.createElement(tag);
            if (cls) e.className = cls;
            if (text !== undefined) e.textContent = text;
            return e;
        }

        function draw(s) {
            S = s;
            const qBox = document.getElementById('questionBox');
            if (s.question) {
                qBox.style.display = 'block';
                document.getElementById('qText').textContent = s.question + (isHost && kiShown ? '\n\nKI-Antwort: ' + kiShown : '');
            } else {
                qBox.style.display = 'none';
                kiShown = null;
            }
            kiHearts(s);
            kiShowForHost();
            renderPlayers();
        }

        // Kachel je Spieler: Kamera, wenn sie läuft, sonst Profilbild. Darunter Name und Herzen.
        function renderPlayers() {
            if (!S || !S.players) return;
            const sig = JSON.stringify([KRCams.isCamOn(), S.players.map(p => [p.id, p.hearts, p.current, p.out, KRCams.showsVideo(p.id), KRCams.isMicOn(p.id)])]);
            if (sig === lastPl) return;
            lastPl = sig;

            const pl = document.getElementById('players');
            pl.innerHTML = '';
            for (const p of S.players) {
                const box = el('div', 'pl' + (p.id === myId ? ' me' : '') + (p.current ? ' current' : '') + (p.out ? ' out' : ''));
                const video = KRCams.createVideo(p.id, p.id === myId);
                if (video) {
                    video.className = 'tile';
                    box.append(video);
                } else {
                    const img = el('img'); img.src = p.avatar; img.alt = '';
                    box.append(img);
                }
                box.append(el('div', 'name', p.name));
                const hearts = el('div', 'hearts');
                for (let i = 0; i < 3; i++) hearts.append(el('span', i < p.hearts ? 'heart-on' : 'heart-off', '♥'));
                box.append(hearts);
                pl.append(box);
            }
        }

        const camBtn = document.getElementById('camBtn');
        const micBtn = document.getElementById('micBtn');

        function updateButtons() {
            camBtn.textContent = KRCams.isCamOn() ? '📷 Kamera aus' : '📷 Kamera an';
            const m = KRCams.micState();
            micBtn.textContent = (m.started && m.enabled) ? '🎤 Mikro aus' : '🎤 Mikro an';
        }

        camBtn.onclick = async () => {
            try { await KRCams.toggle(); }
            catch (e) { alert('Kamera konnte nicht gestartet werden: ' + e.message); }
            updateButtons();
            renderPlayers();
        };

        micBtn.onclick = async () => {
            try { await KRCams.toggleMic(); }
            catch (e) { alert('Mikrofon konnte nicht gestartet werden: ' + e.message); }
            updateButtons();
            renderPlayers();
        };

        // Verbindung zu den anderen Spielern starten
        KRCams.init({
            code: code,
            myId: myId,
            onUpdate: () => { updateButtons(); renderPlayers(); }
        });
        updateButtons();

        load();
    </script>
<script>
// Alle Spieler im Raum folgen dem Moduswechsel des Hosts
(function () {
    const CUR = 'hearts';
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
<script>(function(){try{var c=new URLSearchParams(location.search).get('code');if(c)localStorage.setItem('kr_last_room',JSON.stringify({code:c.toUpperCase(),t:Date.now()}));}catch(e){}})();</script>
<script src="/js/bigtext.js"></script>
<?php require_once dirname(__DIR__, 2) . '/dev_panel_lib.php'; echo dev_panel(strtoupper($_GET['code'] ?? ''), $_SERVER['REQUEST_URI'] ?? '/'); ?>
</body>
</html>
<!-- Version 3.4 -->