<?php
// Version 1.0
// Emoji-Erklärer mit Saboteur: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/emo_lib.php';
emo_schema();
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'emoji_erklaerer')")->execute([$code, $me]);
    header('Location: /modes/emoji_erklaerer/emo.php?code=' . $code);
    exit;
}

$room = emo_q('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?', [$code])->fetch();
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
    <title><?= t('emo.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 88px 16px 40px; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 16px; margin-bottom: 14px; }
        .titel { font-weight: 700; font-size: 1.1rem; margin-bottom: 6px; }
        .hinweis { opacity: .75; font-size: .95rem; }
        .begriff { font-size: 1.6rem; font-weight: 800; color: #ffd166; text-align: center; }
        .emojis { font-size: 3rem; text-align: center; letter-spacing: 8px; min-height: 3.5rem; }
        .btn { background: #7b2ff7; color: #fff; border: none; border-radius: 10px; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        .btn:disabled { opacity: .45; cursor: default; }
        .btn.gross { width: 100%; padding: 14px; font-size: 1.1rem; margin-top: 10px; }
        .feld input { width: 100%; box-sizing: border-box; padding: 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2); background: #2c1a52; color: #fff; font-size: 1.1rem; }
        .zeile { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .richtig { color: #7dffa6; font-weight: 800; }
        .falsch { color: #ff8a8a; font-weight: 800; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('emoji_erklaerer') ?>

    <div class="wrap">
        <h1><?= t('emo.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="titel" id="infoTitel" style="text-align:center"></div>
            <div class="hinweis" id="infoText" style="text-align:center"></div>
        </div>

        <div class="karte" id="emojiKarte" style="display:none">
            <div class="emojis" id="emojiAnzeige"></div>
            <div class="hinweis" id="erklaererZeile" style="text-align:center"></div>
        </div>

        <div class="karte" id="begriffKarte" style="display:none">
            <div class="hinweis" style="text-align:center"><?= t('emo.begriff_label') ?></div>
            <div class="begriff" id="begriffText"></div>
        </div>

        <div class="karte" id="erklaerKarte" style="display:none">
            <div class="hinweis" style="margin-bottom:8px"><?= t('emo.erklaer_hinweis') ?></div>
            <div class="feld"><input id="emojiFeld" type="text" placeholder="🐱 🌧️ ☂️"></div>
            <button class="btn gross" id="emojiBtn" type="button"><?= t('emo.emojis_senden') ?></button>
            <div class="status" id="erklaerStatus"></div>
        </div>

        <div class="karte" id="ratKarte" style="display:none">
            <div class="hinweis" id="rolleHinweis" style="margin-bottom:8px"></div>
            <div class="feld"><input id="tippFeld" type="text" maxlength="60" placeholder="<?= htmlspecialchars(t('emo.tipp_platzhalter'), ENT_QUOTES) ?>"></div>
            <button class="btn gross" id="tippBtn" type="button"><?= t('emo.tipp_senden') ?></button>
            <div class="status" id="ratStatus"></div>
            <div class="hinweis" id="ratFortschritt"></div>
        </div>

        <div class="karte" id="abstimmKarte" style="display:none">
            <div class="titel"><?= t('emo.abstimm_titel') ?></div>
            <div class="hinweis" style="margin-bottom:8px"><?= t('emo.abstimm_text') ?></div>
            <div id="zeilen"></div>
            <div class="hinweis" id="fortschritt"></div>
        </div>

        <div class="karte" id="endeKarte" style="display:none">
            <div class="titel"><?= t('emo.ende_titel') ?></div>
            <div id="endeText" style="white-space:pre-line"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"></button>
                <button class="btn" id="abstimmBtn" type="button"><?= t('emo.abstimmung_oeffnen') ?></button>
                <button class="btn" id="auszaehlBtn" type="button"><?= t('emo.auszaehlen') ?></button>
                <button class="btn" id="resetBtn" type="button"><?= t('emo.reset') ?></button>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const CODE = <?= json_encode($code) ?>;
        const API = '/modes/emoji_erklaerer/emo_api.php?code=' + encodeURIComponent(CODE);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('emo.')) ?>;
        const $ = (id) => document.getElementById(id);
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let S = null;
        let busy = false;

        async function call(action, data) {
            const fd = new FormData();
            fd.append('action', action);
            for (const k in (data || {})) fd.append(k, data[k]);
            const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
            try { return await r.json(); }
            catch (e) { console.error('Emoji-Erklärer: Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.zu_wenige, emojis: TX.emoji_fehler, tipp: TX.tipp_fehler,
                nicht_raten: TX.laeuft, nicht_erklaeren: TX.laeuft, nicht_abstimmung: TX.laeuft };
            return map[r.error] || (TX.fehler + ': ' + (r.error || '?'));
        }

        async function refresh() {
            try {
                const r = await fetch(API + '&action=state', { credentials: 'same-origin' });
                const d = await r.json();
                if (d.ok === false) return;
                S = d;
                render();
            } catch (e) { /* Netzfehler: nächster Versuch */ }
        }

        function render() {
            $('infoTitel').textContent = { aus: TX.aus_titel, erklaeren: TX.erklaer_titel, raten: TX.raten_titel,
                abstimmung: TX.abstimm_titel, ende: TX.ende_titel }[S.phase] || '';
            $('infoText').textContent = {
                aus: ME_HOST ? TX.aus_host : TX.aus_text,
                erklaeren: S.ich_erklaerer ? '' : TX.erklaer_warte.replace('{name}', S.erklaererName || '–'),
            }[S.phase] || '';

            $('emojiKarte').style.display = S.emojis && S.phase !== 'erklaeren' ? '' : 'none';
            if (S.emojis) {
                $('emojiAnzeige').textContent = S.emojis;
                $('erklaererZeile').textContent = TX.erklaerer_ist.replace('{name}', S.erklaererName || '–');
            }

            $('begriffKarte').style.display = S.begriff ? '' : 'none';
            if (S.begriff) $('begriffText').textContent = S.begriff;

            $('erklaerKarte').style.display = S.phase === 'erklaeren' && S.ich_erklaerer ? '' : 'none';
            $('ratKarte').style.display = S.phase === 'raten' && !S.ich_erklaerer ? '' : 'none';
            if (S.phase === 'raten' && !S.ich_erklaerer) renderRaten();

            $('abstimmKarte').style.display = S.phase === 'abstimmung' ? '' : 'none';
            if (S.phase === 'abstimmung') renderAbstimmung();

            $('endeKarte').style.display = S.phase === 'ende' ? '' : 'none';
            if (S.phase === 'ende') renderEnde();

            if (ME_HOST) {
                $('startBtn').disabled = !(S.phase === 'aus' || S.phase === 'ende');
                $('startBtn').textContent = S.phase === 'ende' ? TX.neue_runde : TX.start;
                $('abstimmBtn').disabled = S.phase !== 'raten';
                $('auszaehlBtn').disabled = S.phase !== 'abstimmung';
            }
        }

        function renderRaten() {
            let hinweis = S.ich_saboteur ? TX.sab_hinweis : TX.crew_hinweis;
            $('rolleHinweis').textContent = hinweis;
            $('ratFortschritt').textContent = TX.fortschritt_tipp.replace('{n}', S.getippt).replace('{m}', S.zuTippen);
            const feld = $('tippFeld');
            if (document.activeElement !== feld && feld.value === '' && S.meinTipp !== null) feld.value = S.meinTipp;
            $('ratStatus').textContent = S.meinTipp !== null ? TX.gespeichert : '';
        }

        function renderAbstimmung() {
            const box = $('zeilen');
            box.innerHTML = '';
            const eigeneId = (S.spieler.find((p) => p.eigene) || {}).id;
            S.liste.forEach((e) => {
                const zeile = document.createElement('div');
                zeile.className = 'zeile';
                const links = document.createElement('div');
                links.innerHTML = esc(e.name) + ': „' + esc(e.text) + '“ <span class="' + (e.richtig ? 'richtig' : 'falsch') + '">' + (e.richtig ? '✔' : '✖') + '</span>' + (e.id === eigeneId ? ' ' + esc(TX.du) : '');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn';
                btn.disabled = e.id === eigeneId;
                btn.textContent = S.meineStimme === e.id ? '✔ ' + TX.gewaehlt : TX.waehlen;
                btn.addEventListener('click', async () => {
                    if (busy) return;
                    busy = true;
                    const r = await call('vote', { ziel: e.id });
                    busy = false;
                    if (!r.ok) $('hostStatus').textContent = fehlerText(r);
                    refresh();
                });
                zeile.append(links, btn);
                box.appendChild(zeile);
            });
            $('fortschritt').textContent = TX.fortschritt.replace('{n}', S.abgestimmt).replace('{m}', S.abstimmende);
        }

        function renderEnde() {
            let text = TX.begriff_war.replace('{begriff}', S.begriff || '–') + '\n';
            if (S.aufloesung.length) text += TX.saboteur_war.replace('{namen}', S.aufloesung.join(', ')) + '\n';
            text += S.gewinner === 'crew' ? TX.crew_gewinnt : TX.saboteur_gewinnt;
            if (S.gefangen) text += '\n' + TX.gefangen.replace('{name}', S.gefangen);
            $('endeText').textContent = text;
        }

        $('emojiBtn').addEventListener('click', async () => {
            const r = await call('emojis', { emojis: $('emojiFeld').value });
            $('erklaerStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('tippBtn').addEventListener('click', async () => {
            const r = await call('tipp', { text: $('tippFeld').value });
            $('ratStatus').textContent = r.ok ? TX.gespeichert : fehlerText(r);
            refresh();
        });
        $('resetBtn').addEventListener('click', async () => {
            if (!confirm(TX.reset_frage)) return;
            const r = await call('reset');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('startBtn').addEventListener('click', async () => {
            const r = await call('start');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('abstimmBtn').addEventListener('click', async () => {
            const r = await call('abstimmung');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('auszaehlBtn').addEventListener('click', async () => {
            const r = await call('auszaehlen');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });

        refresh();
        setInterval(refresh, 1000);
    })();
    </script>
</body>
</html>
