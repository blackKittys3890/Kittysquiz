<?php
// Version 2.24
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
        elseif ($newMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . $code); exit; }
        else { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . $code); exit; }
    }
}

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
if ($currentMode !== 'dumm_drauf') {
    if ($currentMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . urlencode($code)); exit; }
    elseif ($currentMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . urlencode($code)); exit; }
    else { header('Location: /modes/board/board.php?code=' . urlencode($code)); exit; }
}

db()->prepare('
    INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()
')->execute([(int)$room['id'], $user['id'], $user['name'] ?? $user['username'], $user['avatar']]);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hau drauf – <?= htmlspecialchars($code) ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .top { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        .score { font-size: 26px; font-weight: 900; color: #ffd23f; }
        .prog { opacity: .75; font-size: 15px; }
        .card { max-width: 900px; margin: 26px auto; background: rgba(255,255,255,.07); border: 2px solid #ffd23f55;
            border-radius: 22px; padding: 28px; text-align: center; }
        .word { font-size: 56px; font-weight: 900; letter-spacing: 1px; margin: 6px 0 16px; }
        .tip { font-size: 22px; margin: 10px 0; padding: 12px 16px; border-radius: 14px; background: rgba(0,0,0,.25); }
        .tip b { color: #ffd23f; }
        .hint { opacity: .7; font-size: 15px; margin-top: 12px; }
        .sol { margin-top: 18px; font-size: 26px; font-weight: 800; color: #9ff0ff; }
        .pointe { margin-top: 12px; font-size: 20px; font-style: italic; opacity: .95; }
        .btn { padding: 12px 18px; margin: 6px; border: none; border-radius: 12px; font-weight: 900; font-size: 16px; cursor: pointer;
            background: #7b2ff7; color: #fff; }
        .btn.gold { background: #ffd23f; color: #2a1b00; }
        .btn.green { background: #2bb673; }
        .btn.grey { background: #4a4a66; }
        .btn.red { background: #ff4d6d; }
        .btn:disabled { opacity: .4; cursor: default; }
        .ctrl { display: flex; justify-content: center; flex-wrap: wrap; gap: 10px; margin: 12px 0; }
        .players { display: flex; flex-wrap: wrap; justify-content: center; gap: 14px; margin-top: 10px; }
        .pl { text-align: center; font-size: 15px; }
        .pl img { width: 58px; height: 58px; border-radius: 50%; border: 3px solid #9ff0ff; display: block; margin: 0 auto 4px; background: #222; }
        .pl .tile { width: 150px; height: 112px; object-fit: cover; border-radius: 14px; border: 3px solid #9ff0ff;
            background: #000; display: block; margin: 0 auto 4px; }
        .pl.me img, .pl.me .tile { border-color: #ffd23f; }
        .pl .status { font-size: 14px; opacity: .8; margin-top: 2px; }
        .big { font-size: 34px; font-weight: 900; color: #ffd23f; margin: 16px 0; }
        .lobby { font-size: 22px; opacity: .85; }
        .flash { color: #ffd23f; min-height: 22px; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>

    <div class="top" style="margin-top: 88px;">
        <div><b>Hau drauf</b> · Raum <?= htmlspecialchars($code) ?></div>
        <div class="score" id="score"></div>
    </div>

    <div class="kr-bar" id="krBar"></div>

    <div class="card" id="card"></div>

    <div class="kr-tiles" id="players"></div>

    <link rel="stylesheet" href="/css/kr-tiles.css?v=4">
    <script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.js"></script>
    <script src="/js/kr-cams.js?v=3"></script>
    <script src="/js/kr-tiles.js?v=1"></script>
    <script>
        const code = <?= json_encode($code) ?>;
        const myId = <?= json_encode((string)$user['id']) ?>;
        const isHost = <?= json_encode($isHost) ?>;
        const IS_TEST = <?= json_encode(!empty($user['test'])) ?>;
        const kiAsked = {};
        let kiGuess = null;
        let S = null;

        // KI-Testspieler: rät den Begriff, sobald ein Tipp offen ist (einmal pro Tipp-Stufe)
        async function kiDd(s) {
            if (!s || s.phase !== 'play' || !s.term) return;
            const key = s.term.word + '|' + s.tipLevel;
            // Host: ein eigenes Testkonto im Raum rät mit (Developer-Modus, nur das erste, weil nur eine Vermutung angezeigt wird)
            const who = isHost ? ((window.DEV_TESTS || [])[0] || null) : null;
            if (!IS_TEST && !who) return;
            if (kiAsked[key + '|' + (who || 'self')]) return;
            kiAsked[key + '|' + (who || 'self')] = true;
            await new Promise(r => setTimeout(r, 2000 + Math.random() * 3000));
            try {
                const q = who ? '?as=' + encodeURIComponent(who) : '';
                await fetch('/modes/dumm_drauf/ki_testspieler.php' + q, { method: 'POST', body: new URLSearchParams({ code }), cache: 'no-store' });
            } catch (e) {}
        }

        // Host sieht die KI-Vermutung während des Begriffs
        async function kiShowHost(s) {
            if (!isHost || !s || s.phase !== 'play') { if (kiGuess !== null) { kiGuess = null; lastSig = ''; } return; }
            try {
                const r = await fetch('/modes/dumm_drauf/ki_testspieler.php?show=1&code=' + encodeURIComponent(code), { cache: 'no-store' });
                const j = await r.json();
                const g = j.ok ? j.guess : null;
                if (g !== kiGuess) { kiGuess = g; lastSig = ''; draw(); }
            } catch (e) {}
        }
        let lastSig = '';
        let lastPl = '';

        function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }
        function btn(label, cls, fn, disabled = false) { const b = el('button', 'btn ' + (cls || ''), label); b.type = 'button'; b.disabled = disabled; b.onclick = fn; return b; }

        const ERR = { running: 'Das Spiel läuft schon.', noterms: 'Keine Begriffe mehr übrig.', noactive: 'Gerade nicht möglich.', maxtip: 'Alle Tipps sind schon offen.', host: 'Nur der Host darf das.' };

        async function act(action, data = {}) {
            const body = new URLSearchParams({ code, action, ...data });
            const res = await fetch('dd_api.php', { method: 'POST', body, cache: 'no-store' });
            if (!res.ok) { const j = await res.json().catch(() => ({})); alert(ERR[j.error] || 'Fehler.'); }
            load();
        }

        async function load() {
            try {
                const res = await fetch('dd_api.php?code=' + encodeURIComponent(code), { cache: 'no-store' });
                if (res.ok) { S = await res.json(); draw(); renderPlayers(); kiDd(S); kiShowHost(S); }
                else { document.getElementById('card').textContent = 'Serverfehler beim Laden (HTTP ' + res.status + ').'; }
            } catch (e) {
                document.getElementById('card').textContent = 'Verbindungsfehler beim Laden.';
            }
            setTimeout(load, 1000);
        }

        function draw() {
            const sig = JSON.stringify(S);
            if (sig === lastSig) return;
            lastSig = sig;

            document.getElementById('score').textContent = S.score + ' Punkte';

            const card = document.getElementById('card');
            card.innerHTML = '';

            if (S.phase === 'lobby') {
                card.append(el('div', 'lobby', 'Hau drauf wartet auf den Start.'));
                if (isHost) {
                    card.append(el('div', 'hint', 'Wie viele Begriffe sollen gespielt werden?'));
                    const sel = document.createElement('select');
                    sel.id = 'totalSel';
                    for (const n of [5, 10, 15]) sel.append(new Option(n + ' Begriffe', String(n), n === 10, n === 10));
                    card.append(sel, btn('Spiel starten', 'gold', () => act('start', { total: sel.value })));
                }
            }
            else if (S.phase === 'over') {
                card.append(el('div', 'big', 'Schluss! Ergebnis: ' + S.score + ' Punkte'));
                card.append(el('div', 'hint', 'Ihr habt ' + S.done + ' Begriffe bearbeitet.'));
                if (isHost) card.append(btn('Neues Spiel', 'gold', () => act('start', { total: 10 })));
            }
            else if (S.term) {
                card.append(el('div', 'prog', `Begriff ${S.done + (S.phase === 'play' ? 1 : 0)} von ${S.total}`));
                card.append(el('div', 'word', S.term.word));

                for (let i = 0; i < S.term.tips.length; i++) {
                    const t = el('div', 'tip');
                    t.append(el('b', '', `Tipp ${i + 1}: `), document.createTextNode(S.term.tips[i]));
                    card.append(t);
                }

                if (S.phase === 'play') {
                    card.append(el('div', 'hint', `Wert bei richtiger Lösung jetzt: ${S.nextValue} Punkte`));
                    if (isHost) {
                        if (kiGuess) card.append(el('div', 'hint', 'KI-Vermutung: ' + kiGuess));
                        const row = el('div');
                        row.append(
                            btn(S.tipLevel >= 3 ? 'Keine Tipps mehr' : `Tipp ${S.tipLevel + 1} zeigen`, 'grey',
                                () => act('tip'), S.tipLevel >= 3),
                            btn('✓ Gelöst', 'green', () => act('solved')),
                            btn('Überspringen', 'red', () => act('skip')),
                        );
                        card.append(row);
                    } else {
                        card.append(el('div', 'hint', 'Ruft Lösungen laut in den Raum. Der Host klickt, wenn ihr es habt.'));
                    }
                }

                if (S.phase === 'reveal') {
                    card.append(el('div', 'sol', 'Auflösung: ' + S.term.solution));
                    card.append(el('div', 'pointe', '„' + S.term.pointe + '“'));
                    card.append(el('div', 'flash', S.lastResult === 'solved' ? '🎉 Gelöst!' : 'Diesmal nicht.'));
                    if (isHost) {
                        card.append(btn(S.done >= S.total ? 'Ergebnis zeigen' : 'Nächster Begriff', 'gold', () => act('next')));
                    }
                }

                if (isHost && S.phase !== 'over') {
                    card.append(el('div', 'hint', ''));
                    card.append(btn('Spiel beenden', 'grey', () => { if (confirm('Spiel beenden?')) act('reset'); }));
                }
            }
        }

        // Spielerkacheln kommen aus der gemeinsamen Kachel-Ansicht
        function renderPlayers() {
            KRTiles.setPlayers(S ? S.players : []);
        }

        KRTiles.mount({ code: code, myId: myId, grid: 'players', bar: 'krBar' });

        load();
    </script>
    <script>
    // Alle Spieler im Raum folgen dem Moduswechsel des Hosts
    (function () {
        const CUR = 'dumm_drauf';
        const PAGES = { points: '/modes/board/board.php', hearts: '/modes/herzen/herzen.php', last_man_standing: '/modes/last_man_standing/lms.php', dumm_drauf: '/modes/dumm_drauf/dumm_drauf.php', eingestuhlt: '/modes/eingestuhlt/eingestuhlt.php', werwolf: '/modes/werwolf/werwolf.php', stadt_land_fluss: '/modes/stadt_land_fluss/slf.php', montagsmaler: '/modes/montagsmaler/mm.php', aktivitaet: '/modes/aktivitaet/raum.php', higher_lower: '/modes/higher_lower/raum.php' };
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
<?php require_once dirname(__DIR__, 2) . '/dev_panel_lib.php'; echo dev_panel(strtoupper($_GET['code'] ?? ''), $_SERVER['REQUEST_URI'] ?? '/'); ?>
<?php require_once dirname(__DIR__) . '/mode_redirect.php'; echo mode_redirect_script('dumm_drauf'); ?>
</body>
</html>
<!-- Version 2.12 -->