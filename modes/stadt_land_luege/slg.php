<?php
// Version 1.0
// Stadt, Land, Lüge: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/slg_lib.php';
slg_schema(); // Tabellen werden beim Öffnen automatisch angelegt
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'stadt_land_luege')")->execute([$code, $me]);
    header('Location: /modes/stadt_land_luege/slg.php?code=' . $code);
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
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);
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
    <title><?= t('slg.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 88px 16px 40px; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 16px; margin-bottom: 14px; }
        .titel { font-weight: 700; font-size: 1.1rem; margin-bottom: 6px; }
        .hinweis { opacity: .75; font-size: .95rem; }
        .buchstabe { font-size: 4rem; font-weight: 900; text-align: center; color: #ffd166; line-height: 1; }
        .btn { background: #7b2ff7; color: #fff; border: none; border-radius: 10px; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        .btn:disabled { opacity: .45; cursor: default; }
        .btn.gross { width: 100%; padding: 14px; font-size: 1.1rem; }
        .feld { margin: 8px 0; }
        .feld label { display: block; font-weight: 600; margin-bottom: 4px; }
        .feld input { width: 100%; box-sizing: border-box; padding: 10px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2); background: #2c1a52; color: #fff; }
        .feld input.markiert { border-color: #ff6ec7; }
        .kat-titel { font-weight: 800; margin-top: 12px; color: #ffd166; }
        .eintrag { padding: 4px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .ziel { display: flex; justify-content: space-between; width: 100%; margin: 6px 0; background: #2c1a52; color: #fff; border: 2px solid transparent; border-radius: 10px; padding: 12px 14px; font-size: 1rem; cursor: pointer; }
        .ziel.gewaehlt { border-color: #ffd166; }
        .ziel:disabled { cursor: default; opacity: .75; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('stadt_land_luege') ?>

    <div class="wrap">
        <h1><?= t('slg.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="buchstabe" id="buchstabe">?</div>
            <div class="titel" id="infoTitel" style="text-align:center; margin-top:8px"></div>
            <div class="hinweis" id="infoText" style="text-align:center"></div>
            <div class="titel" id="countdown" style="text-align:center; color:#ff6ec7"></div>
        </div>

        <div class="karte" id="schreibKarte" style="display:none">
            <div class="hinweis" id="markHinweis"></div>
            <div id="felder"></div>
            <button class="btn gross" id="fertigBtn" type="button"><?= t('slg.fertig') ?></button>
            <div class="status" id="eigenStatus"></div>
        </div>

        <div class="karte" id="abstimmKarte" style="display:none">
            <div class="titel"><?= t('slg.abstimm_titel') ?></div>
            <div id="antwortListe"></div>
            <div class="titel" style="margin-top:10px"><?= t('slg.wer_schummelt') ?></div>
            <div id="zielListe"></div>
            <div class="hinweis" id="fortschritt"></div>
        </div>

        <div class="karte" id="endeKarte" style="display:none">
            <div class="titel"><?= t('slg.aufloesung') ?></div>
            <div id="endeText" style="white-space:pre-line"></div>
        </div>

        <div class="karte" id="lostopfKarte">
            <div class="titel"><?= t('slg.lostopf_titel') ?></div>
            <div class="hinweis"><?= t('slg.lostopf_hinweis') ?></div>
            <div style="display:flex; gap:8px; margin-top:8px; flex-wrap:wrap">
                <input type="text" id="lostopfInput" maxlength="60" class="input" style="flex:1; min-width:160px" placeholder="<?= t('slg.lostopf_platzhalter') ?>">
                <button class="btn" id="lostopfAdd" type="button"><?= t('slg.lostopf_add') ?></button>
            </div>
            <div class="status" id="lostopfStatus"></div>
            <div id="lostopfListe" style="margin-top:8px"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"></button>
                <button class="btn" id="abstimmBtn" type="button"><?= t('slg.abstimmung_oeffnen') ?></button>
                <button class="btn" id="auszaehlBtn" type="button"><?= t('slg.auszaehlen') ?></button>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const API = '/modes/stadt_land_luege/slg_api.php?code=' + encodeURIComponent(<?= json_encode($code) ?>);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('slg.')) ?>;
        const $ = (id) => document.getElementById(id);
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let S = null;
        let offset = 0;
        let busy = false;
        let gebaut = -1;
        const speicherTimer = {};

        async function call(action, data) {
            const fd = new FormData();
            fd.append('action', action);
            for (const k in (data || {})) fd.append(k, data[k]);
            const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
            try { return await r.json(); }
            catch (e) { console.error('SLG Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.zu_wenige, nicht_schreiben: TX.laeuft, nicht_abstimmung: TX.laeuft, kat: TX.fehler };
            return map[r.error] || (TX.fehler + ': ' + (r.error || '?'));
        }

        async function refresh() {
            try {
                const r = await fetch(API + '&action=state', { credentials: 'same-origin' });
                const d = await r.json();
                if (d.ok === false) return;
                offset = d.now_ms - Date.now();
                S = d;
                render();
            } catch (e) { /* Netzfehler: nächster Versuch */ }
        }

        function restSek() {
            if (!S || !S.ende_ms || S.phase !== 'schreiben') return null;
            return Math.max(0, (S.ende_ms - (Date.now() + offset)) / 1000);
        }

        function renderLostopf() {
            const box = $('lostopfListe');
            const liste = (S.lostopf || []).map((e) => e.kategorie + '|' + e.name + '|' + e.eigene).join(';');
            if (box.dataset.liste === liste) return;
            box.dataset.liste = liste;
            box.innerHTML = '';
            if (!S.lostopf || !S.lostopf.length) {
                box.innerHTML = '<div class="hinweis">' + esc(TX.lostopf_leer) + '</div>';
                return;
            }
            S.lostopf.forEach((e) => {
                const zeile = document.createElement('div');
                zeile.className = 'zeile' + (e.eigene ? ' eigene' : '');
                zeile.innerHTML = '<span>' + esc(e.kategorie) + ' <small>(' + esc(e.name) + ')</small></span>';
                if (e.eigene) {
                    const x = document.createElement('button');
                    x.className = 'btn';
                    x.type = 'button';
                    x.textContent = '✕';
                    x.dataset.kat = e.kategorie;
                    zeile.appendChild(x);
                }
                box.appendChild(zeile);
            });
        }

        function render() {
            $('buchstabe').textContent = S.buchstabe || '?';
            renderLostopf();
            const titel = { aus: TX.aus_titel, schreiben: TX.schreiben_titel, abstimmung: TX.abstimm_titel, ende: TX.ende_titel }[S.phase] || '';
            $('infoTitel').textContent = titel;
            $('infoText').textContent = {
                aus: ME_HOST ? TX.aus_host : TX.aus_text,
                schreiben: TX.schreiben_text,
                abstimmung: TX.abstimm_text,
                ende: '',
            }[S.phase] || '';

            // Countdown
            const rest = restSek();
            $('countdown').textContent = rest !== null ? TX.countdown.replace('{s}', Math.ceil(rest)) : '';

            // Schreiben
            $('schreibKarte').style.display = S.phase === 'schreiben' ? '' : 'none';
            if (S.phase === 'schreiben') {
                if (gebaut !== S.runde) buildFelder();
                const markiert = S.ich_imposter ? TX.markiert_hinweis.replace('{liste}', S.markiert.join(', ')) : '';
                $('markHinweis').textContent = markiert;
                $('fertigBtn').disabled = S.fertig;
                $('fertigBtn').textContent = S.fertig ? TX.wartet : TX.fertig;
            }

            $('abstimmKarte').style.display = S.phase === 'abstimmung' ? '' : 'none';
            if (S.phase === 'abstimmung') renderAbstimmung();

            $('endeKarte').style.display = S.phase === 'ende' ? '' : 'none';
            if (S.phase === 'ende') renderEnde();

            if (ME_HOST) {
                $('startBtn').disabled = !(S.phase === 'aus' || S.phase === 'ende');
                $('startBtn').textContent = S.phase === 'ende' ? TX.neue_runde : TX.start;
                $('abstimmBtn').disabled = S.phase !== 'schreiben';
                $('auszaehlBtn').disabled = S.phase !== 'abstimmung';
            }
        }

        function buildFelder() {
            gebaut = S.runde;
            const box = $('felder');
            box.innerHTML = '';
            S.kategorien.forEach((kat, i) => {
                const wrap = document.createElement('div');
                wrap.className = 'feld';
                const label = document.createElement('label');
                label.textContent = kat + ' (' + S.buchstabe + ')';
                const inp = document.createElement('input');
                inp.type = 'text';
                inp.maxLength = 60;
                inp.dataset.kat = String(i);
                inp.value = S.meine[String(i)] || '';
                inp.addEventListener('input', () => {
                    clearTimeout(speicherTimer[i]);
                    speicherTimer[i] = setTimeout(() => speichern(i, inp.value), 500);
                });
                inp.addEventListener('blur', () => speichern(i, inp.value));
                wrap.append(label, inp);
                box.appendChild(wrap);
            });
        }

        async function speichern(i, text) {
            const r = await call('speichern', { kat: i, antwort: text });
            $('eigenStatus').textContent = r.ok ? TX.gespeichert : fehlerText(r);
        }

        function renderAbstimmung() {
            const box = $('antwortListe');
            box.innerHTML = '';
            S.liste.forEach((k) => {
                const titel = document.createElement('div');
                titel.className = 'kat-titel';
                titel.textContent = k.kategorie;
                box.appendChild(titel);
                k.eintraege.forEach((e) => {
                    const z = document.createElement('div');
                    z.className = 'eintrag';
                    z.textContent = e.text + ' – ' + e.name;
                    box.appendChild(z);
                });
            });
            const ziele = $('zielListe');
            ziele.innerHTML = '';
            S.spieler.forEach((p) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'ziel' + (S.meineStimme === p.id ? ' gewaehlt' : '');
                btn.disabled = p.eigene;
                btn.innerHTML = '<span>' + esc(p.name) + (p.eigene ? ' ' + TX.du : '') + '</span><span>' + (S.meineStimme === p.id ? '✔' : '') + '</span>';
                btn.addEventListener('click', async () => {
                    if (busy) return;
                    busy = true;
                    const r = await call('vote', { ziel: p.id });
                    busy = false;
                    if (!r.ok) $('hostStatus').textContent = fehlerText(r);
                    refresh();
                });
                ziele.appendChild(btn);
            });
            $('fortschritt').textContent = TX.fortschritt.replace('{n}', S.abgestimmt).replace('{m}', S.abstimmende);
        }

        function renderEnde() {
            const imp = (S.aufloesung || []).join(', ');
            let text = TX.imposter_war.replace('{namen}', imp) + '\n';
            text += S.gewinner === 'crew' ? TX.crew_gewinnt : TX.imposter_gewinnt;
            if (S.gefangen) text += '\n' + TX.gefangen.replace('{name}', S.gefangen);
            $('endeText').textContent = text;
        }

        $('lostopfAdd').addEventListener('click', async () => {
            const text = $('lostopfInput').value.trim();
            if (!text) return;
            const r = await call('lostopf_add', { kategorie: text });
            $('lostopfStatus').textContent = r.ok ? '' : fehlerText(r);
            if (r.ok) $('lostopfInput').value = '';
            refresh();
        });
        $('lostopfListe').addEventListener('click', async (ev) => {
            const btn = ev.target.closest('button[data-kat]');
            if (!btn) return;
            const r = await call('lostopf_del', { kategorie: btn.dataset.kat });
            $('lostopfStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('startBtn').addEventListener('click', async () => {
            const r = await call('start');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('fertigBtn').addEventListener('click', async () => {
            // Vor dem Fertig-Melden die letzten Eingaben sichern
            document.querySelectorAll('#felder input').forEach((inp) => speichern(Number(inp.dataset.kat), inp.value));
            const r = await call('fertig');
            $('eigenStatus').textContent = r.ok ? '' : fehlerText(r);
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
