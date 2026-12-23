<?php
// Version 1.1
// Kategorien-Bombe: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/kb_lib.php';
kb_schema(); // Tabellen werden beim Öffnen automatisch angelegt
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'kategorien_bombe')")->execute([$code, $me]);
    header('Location: /modes/kategorien_bombe/kb.php?code=' . $code);
    exit;
}

$st = db()->prepare('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) { http_response_code(404); echo 'Raum nicht gefunden.'; exit; }

db()->prepare('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()')
    ->execute([$room['id'], $me, $user['name'] ?? ($user['username'] ?? ''), $user['avatar'] ?? null]);
$isHost = (string)$room['host_id'] === $me;
$codeEsc = htmlspecialchars($code, ENT_QUOTES);

require_once dirname(__DIR__) . '/host_settings_lib.php';
require_once dirname(__DIR__) . '/mode_redirect.php';
if ($isHost && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = (string)$_POST['switch_mode'];
    if (array_key_exists($newMode, hs_mode_urls()) && mode_selectable($newMode)) {
        db()->prepare('UPDATE kr_rooms SET mode = ? WHERE id = ?')->execute([$newMode, $room['id']]);
        header('Location: ' . hs_mode_url($newMode, $code));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="<?= kr_lang() ?>">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= t('kb.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 88px 16px 40px; text-align: center; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 16px; margin-bottom: 14px; }
        .bombe { width: 200px; height: 200px; margin: 10px auto; border-radius: 50%; background: radial-gradient(circle at 35% 30%, #5a3d7a, #1d0f33); display: flex; align-items: center; justify-content: center; font-size: 3.2rem; font-weight: 800; border: 4px solid #7b2ff7; box-shadow: 0 0 30px rgba(123,47,247,.5); }
        .bombe.heiss { border-color: #ff6ec7; box-shadow: 0 0 40px rgba(255,110,199,.8); animation: puls .5s infinite alternate; }
        .bombe.explodiert { border-color: #ff4d4d; background: radial-gradient(circle, #ff8a3d, #7a1010); animation: boom .6s; }
        @keyframes puls { from { transform: scale(1); } to { transform: scale(1.06); } }
        @keyframes boom { 0% { transform: scale(1); } 40% { transform: scale(1.25); } 100% { transform: scale(1); } }
        .kat { font-size: 1.4rem; font-weight: 800; margin: 6px 0; }
        .buchstabe { font-size: 1.1rem; opacity: .9; }
        .hinweis { opacity: .75; font-size: .95rem; }
        .btn { background: #7b2ff7; color: #fff; border: none; border-radius: 12px; padding: 14px 22px; font-weight: 800; font-size: 1.1rem; cursor: pointer; }
        .btn.gross { width: 100%; padding: 22px; font-size: 1.4rem; background: linear-gradient(90deg, #7b2ff7, #ff6ec7); }
        .btn:disabled { opacity: .45; cursor: default; }
        .zeile { display: flex; justify-content: space-between; padding: 6px 4px; border-bottom: 1px solid rgba(255,255,255,0.08); text-align: left; }
        .zeile.eigene { font-weight: 700; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('kategorien_bombe') ?>

    <div class="wrap">
        <h1><?= t('kb.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="bombe" id="bombe">–</div>
            <div class="kat" id="kat"></div>
            <div class="buchstabe" id="buchstabe"></div>
            <div class="hinweis" id="info" style="margin-top:8px"></div>
            <div id="aktion" style="margin-top:12px"></div>
        </div>

        <div class="karte">
            <div style="font-weight:800; margin-bottom:6px"><?= t('kb.punkte') ?></div>
            <div id="punkteListe"></div>
            <div class="hinweis" style="margin-top:6px"><?= t('kb.punkte_hinweis') ?></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"><?= t('kb.start') ?></button>
                <button class="btn" id="stopBtn" type="button"><?= t('kb.stopp') ?></button>
            </div>
            <div style="margin-top:10px">
                <label for="uebergabeSel" style="font-weight:700"><?= t('kb.uebergabe') ?></label>
                <select id="uebergabeSel" class="input" style="margin-top:4px; width:100%">
                    <option value="spieler"><?= t('kb.uebergabe_spieler') ?></option>
                    <option value="host"><?= t('kb.uebergabe_host') ?></option>
                </select>
            </div>
            <div id="hostWeiter" style="display:none; margin-top:10px">
                <div class="hinweis"><?= t('kb.waehlen') ?></div>
                <div style="display:flex; gap:8px; margin-top:6px; flex-wrap:wrap">
                    <select id="zielSel" class="input" style="flex:1; min-width:140px"></select>
                    <button class="btn" id="weitergebenBtn" type="button"><?= t('kb.weitergeben') ?></button>
                </div>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const API = '/modes/kategorien_bombe/kb_api.php?code=' + encodeURIComponent(<?= json_encode($code) ?>);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('kb.')) ?>;
        const $ = (id) => document.getElementById(id);
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let S = null;
        let offset = 0;            // Serverzeit minus lokale Zeit
        let letzteBombe = null;    // Erkennt eine neue Bombe (ende_ms)
        let letzterTick = -1;
        let busy = false;
        let audio = null;

        function piep(frequenz = 880, dauer = 0.12, lautstaerke = 0.15) {
            try {
                audio = audio || new (window.AudioContext || window.webkitAudioContext)();
                const osc = audio.createOscillator();
                const gain = audio.createGain();
                osc.frequency.value = frequenz;
                gain.gain.value = lautstaerke;
                osc.connect(gain).connect(audio.destination);
                osc.start();
                osc.stop(audio.currentTime + dauer);
            } catch (e) { /* Ton nicht verfügbar */ }
        }
        function vibrieren(muster) {
            if (navigator.vibrate) navigator.vibrate(muster);
        }

        async function call(action, extra = {}) {
            const fd = new FormData();
            fd.append('action', action);
            Object.entries(extra).forEach(([k, v]) => fd.append(k, v));
            const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
            try { return await r.json(); }
            catch (e) { console.error('KB Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.zu_wenige, nicht_halter: TX.nicht_halter, nicht_laeuft: TX.laeuft };
            return map[r.error] || (TX.fehler + ': ' + (r.error || '?'));
        }

        async function refresh() {
            try {
                const r = await fetch(API + '&action=state', { credentials: 'same-origin' });
                const d = await r.json();
                if (d.ok === false) return;
                offset = d.now_ms - Date.now();
                const neu = d.phase === 'laeuft' && d.ende_ms !== letzteBombe;
                S = d;
                if (neu) {
                    letzteBombe = d.ende_ms;
                    letzterTick = -1;
                    piep(660, 0.25);
                    if (d.ich_halter) vibrieren([250, 120, 250]);
                }
                if (d.phase === 'explodiert' && letzteBombe !== -2) {
                    letzteBombe = -2;
                    piep(180, 0.6, 0.3);
                    vibrieren([600]);
                }
                render();
            } catch (e) { /* Netzfehler: nächster Versuch */ }
        }

        function restSek() {
            if (!S) return 0;
            if (S.phase === 'laeuft') return Math.max(0, (S.ende_ms - (Date.now() + offset)) / 1000);
            return 0;
        }

        function tick() {
            if (!S || S.phase !== 'laeuft') return;
            const rest = restSek();
            const sek = Math.ceil(rest);
            $('bombe').textContent = sek > 0 ? sek : '0';
            $('bombe').className = 'bombe' + (rest <= 5 ? ' heiss' : '');
            if (rest <= 5 && sek !== letzterTick && sek > 0) {
                letzterTick = sek;
                piep(sek <= 2 ? 1000 : 700, 0.08);
                if (S.ich_halter) vibrieren(60);
            }
        }

        function render() {
            $('bombe').className = 'bombe';
            if (S.phase === 'aus') {
                $('bombe').textContent = '💣';
                $('kat').textContent = TX.aus_titel;
                $('buchstabe').textContent = '';
                $('info').textContent = ME_HOST ? TX.aus_host : TX.aus_text;
            } else if (S.phase === 'laeuft') {
                $('kat').textContent = S.kategorie;
                $('buchstabe').textContent = (S.buchstabe ? TX.buchstabe + ' ' + S.buchstabe : '');
                $('info').textContent = S.ich_halter
                    ? (S.uebergabe === 'host' ? TX.host_gibt_info : TX.du_halter)
                    : TX.weiter_gibt.replace('{name}', S.halter ? S.halter.name : '–');
                tick();
            } else if (S.phase === 'wartet') {
                $('bombe').textContent = '💣';
                $('kat').textContent = TX.wartet_titel;
                $('buchstabe').textContent = '';
                $('info').textContent = ME_HOST ? TX.wartet_host : TX.wartet_text;
            } else if (S.phase === 'explodiert') {
                $('bombe').textContent = '💥';
                $('bombe').className = 'bombe explodiert';
                $('kat').textContent = TX.boom.replace('{name}', S.halter ? S.halter.name : '–');
                $('buchstabe').textContent = '';
                $('info').textContent = TX.boom_text;
            }

            // Aktion für den Halter
            const aktion = $('aktion');
            aktion.innerHTML = '';
            if (S.ich_halter && S.uebergabe !== 'host') {
                const btn = document.createElement('button');
                btn.className = 'btn gross';
                btn.type = 'button';
                btn.textContent = TX.geschafft;
                btn.addEventListener('click', async () => {
                    if (busy) return;
                    busy = true;
                    const r = await call('weiter');
                    busy = false;
                    if (!r.ok) $('hostStatus').textContent = fehlerText(r);
                    refresh();
                });
                aktion.appendChild(btn);
            }

            renderPunkte();

            if (ME_HOST) {
                $('startBtn').disabled = S.phase !== 'aus';
                $('stopBtn').disabled = S.phase === 'aus';
                $('uebergabeSel').value = S.uebergabe || 'spieler';
                $('uebergabeSel').disabled = S.phase !== 'aus';
                const hostWeiter = S.uebergabe === 'host' && (S.phase === 'laeuft' || S.phase === 'wartet');
                $('hostWeiter').style.display = hostWeiter ? '' : 'none';
                if (hostWeiter) {
                    const sel = $('zielSel');
                    const liste = (S.spieler || []).map((p) => p.id + '|' + p.name + '|' + (S.halter && S.halter.id === p.id ? 1 : 0)).join(';');
                    if (sel.dataset.liste !== liste) {
                        const alt = sel.value;
                        sel.innerHTML = '';
                        (S.spieler || []).forEach((p) => {
                            const o = document.createElement('option');
                            o.value = p.id;
                            o.textContent = p.name + (S.halter && S.halter.id === p.id ? ' ' + TX.aktuell : '');
                            sel.appendChild(o);
                        });
                        if (alt && [...sel.options].some((o) => o.value === alt)) sel.value = alt;
                        sel.dataset.liste = liste;
                    }
                }
            }
        }

        function renderPunkte() {
            const box = $('punkteListe');
            box.innerHTML = '';
            S.punkte.forEach((p) => {
                const zeile = document.createElement('div');
                zeile.className = 'zeile' + (p.eigene ? ' eigene' : '');
                zeile.innerHTML = '<span>' + esc(p.name) + (p.eigene ? ' ' + TX.du : '') + '</span><b>−' + p.minus + '</b>';
                box.appendChild(zeile);
            });
        }

        $('startBtn').addEventListener('click', async () => {
            const r = await call('start');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('uebergabeSel').addEventListener('change', async () => {
            const r = await call('modus', { uebergabe: $('uebergabeSel').value });
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('weitergebenBtn').addEventListener('click', async () => {
            const r = await call('weitergeben', { ziel: $('zielSel').value });
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('stopBtn').addEventListener('click', async () => {
            const r = await call('stop');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });

        refresh();
        setInterval(refresh, 1000);
        setInterval(tick, 200);
    })();
    </script>
</body>
</html>
