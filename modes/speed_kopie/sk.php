<?php
// Version 1.0
// Speed-Kopie: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/sk_lib.php';
sk_schema();
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'speed_kopie')")->execute([$code, $me]);
    header('Location: /modes/speed_kopie/sk.php?code=' . $code);
    exit;
}

$room = sk_q('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?', [$code])->fetch();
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
    <title><?= t('sk.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 88px 16px 40px; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 16px; margin-bottom: 14px; }
        .titel { font-weight: 700; font-size: 1.1rem; margin-bottom: 6px; }
        .hinweis { opacity: .75; font-size: .95rem; }
        .btn { background: #7b2ff7; color: #fff; border: none; border-radius: 10px; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        .btn:disabled { opacity: .45; cursor: default; }
        .btn.gross { width: 100%; padding: 14px; font-size: 1.1rem; margin-top: 10px; }
        .btn.aktiv { background: #ffd166; color: #1a0f2e; }
        .werkzeug { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 8px; }
        .farbe { width: 30px; height: 30px; border-radius: 50%; border: 2px solid #fff; cursor: pointer; padding: 0; }
        .farbe.aktiv { box-shadow: 0 0 0 3px #ffd166; }
        canvas { width: 100%; background: #fff; border-radius: 10px; touch-action: none; display: block; aspect-ratio: 3 / 2; }
        .vorlage { margin-bottom: 8px; }
        .galerie { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 10px; }
        .kopie { background: #fff; border-radius: 10px; padding: 4px; text-align: center; color: #1a0f2e; }
        .kopie img { width: 100%; display: block; border-radius: 6px; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('speed_kopie') ?>

    <div class="wrap">
        <h1><?= t('sk.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="titel" id="infoTitel" style="text-align:center"></div>
            <div class="hinweis" id="infoText" style="text-align:center"></div>
            <div class="titel" id="countdown" style="text-align:center; color:#ff6ec7"></div>
        </div>

        <div class="karte" id="malKarte" style="display:none">
            <div class="hinweis vorlage" style="text-align:center"><?= t('sk.vorlage') ?></div>
            <canvas id="vorlage" width="600" height="400" style="margin-bottom:12px"></canvas>
            <div class="hinweis" style="text-align:center"><?= t('sk.deine_kopie') ?></div>
            <div class="werkzeug">
                <button class="farbe aktiv" type="button" data-farbe="#111111" style="background:#111111"></button>
                <button class="farbe" type="button" data-farbe="#e63946" style="background:#e63946"></button>
                <button class="farbe" type="button" data-farbe="#2a9d8f" style="background:#2a9d8f"></button>
                <button class="farbe" type="button" data-farbe="#457b9d" style="background:#457b9d"></button>
                <button class="farbe" type="button" data-farbe="#f4a261" style="background:#f4a261"></button>
                <button class="btn" type="button" id="radierer"><?= t('sk.radierer') ?></button>
                <button class="btn" type="button" data-stift="3">●</button>
                <button class="btn" type="button" data-stift="8">●●</button>
                <button class="btn" type="button" data-stift="16">●●●</button>
                <button class="btn" type="button" id="rueckgaengig"><?= t('sk.rueckgaengig') ?></button>
                <button class="btn" type="button" id="loeschen"><?= t('sk.loeschen') ?></button>
            </div>
            <canvas id="leinwand" width="600" height="400"></canvas>
            <button class="btn gross" id="abgebenBtn" type="button"><?= t('sk.abgeben') ?></button>
            <div class="status" id="eigenStatus"></div>
        </div>

        <div class="karte" id="voteKarte" style="display:none">
            <div class="titel"><?= t('sk.vote_titel') ?></div>
            <div class="hinweis" style="margin-bottom:8px"><?= t('sk.vote_text') ?></div>
            <div class="galerie" id="galerieVote"></div>
            <div class="hinweis" id="fortschritt"></div>
        </div>

        <div class="karte" id="endeKarte" style="display:none">
            <div class="titel"><?= t('sk.ende_titel') ?></div>
            <div class="galerie" id="galerieEnde"></div>
            <div id="siegerText" style="margin-top:10px"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"></button>
                <button class="btn" id="auszaehlBtn" type="button"><?= t('sk.auszaehlen') ?></button>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const CODE = <?= json_encode($code) ?>;
        const API = '/modes/speed_kopie/sk_api.php?code=' + encodeURIComponent(CODE);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('sk.')) ?>;
        const $ = (id) => document.getElementById(id);
        const MAX_BILD = 400000;
        let S = null;
        let offset = 0;
        let busy = false;
        let gemalt = -1;
        let eigeneFarbe = '#111111';
        let stiftGroesse = 8;
        let radierer = false;
        let zeichnet = false;
        let letzterPunkt = null;
        let undoStapel = [];
        const leinwand = $('leinwand');
        const ctx = leinwand.getContext('2d');

        // Die Motive werden auf beiden Seiten gleich gezeichnet
        const MOTIVE = [
            (c) => { c.strokeRect(180, 180, 240, 160); c.beginPath(); c.moveTo(160, 185); c.lineTo(300, 90); c.lineTo(440, 185); c.stroke(); c.strokeRect(275, 260, 50, 80); },
            (c) => { c.strokeRect(285, 260, 30, 120); c.beginPath(); c.arc(300, 200, 90, 0, Math.PI * 2); c.stroke(); },
            (c) => { c.beginPath(); c.arc(300, 200, 60, 0, Math.PI * 2); c.stroke(); for (let i = 0; i < 8; i++) { const a = i * Math.PI / 4; c.beginPath(); c.moveTo(300 + Math.cos(a) * 85, 200 + Math.sin(a) * 85); c.lineTo(300 + Math.cos(a) * 120, 200 + Math.sin(a) * 120); c.stroke(); } },
            (c) => { c.beginPath(); c.arc(300, 200, 130, 0, Math.PI * 2); c.stroke(); c.beginPath(); c.arc(250, 170, 14, 0, Math.PI * 2); c.fill(); c.beginPath(); c.arc(350, 170, 14, 0, Math.PI * 2); c.fill(); c.beginPath(); c.arc(300, 220, 70, 0.2, Math.PI - 0.2); c.stroke(); },
            (c) => { c.beginPath(); c.ellipse(290, 200, 120, 70, 0, 0, Math.PI * 2); c.stroke(); c.beginPath(); c.moveTo(410, 200); c.lineTo(500, 140); c.lineTo(500, 260); c.closePath(); c.stroke(); c.beginPath(); c.arc(240, 185, 12, 0, Math.PI * 2); c.fill(); },
            (c) => { for (let i = 0; i < 6; i++) { const a = i * Math.PI / 3; c.beginPath(); c.arc(300 + Math.cos(a) * 60, 180 + Math.sin(a) * 60, 50, 0, Math.PI * 2); c.stroke(); } c.beginPath(); c.arc(300, 180, 30, 0, Math.PI * 2); c.stroke(); c.beginPath(); c.moveTo(300, 260); c.lineTo(300, 370); c.stroke(); },
            (c) => { c.beginPath(); c.moveTo(130, 260); c.lineTo(180, 200); c.lineTo(380, 200); c.lineTo(450, 260); c.lineTo(470, 260); c.lineTo(470, 310); c.lineTo(130, 310); c.closePath(); c.stroke(); c.beginPath(); c.arc(220, 315, 35, 0, Math.PI * 2); c.stroke(); c.beginPath(); c.arc(390, 315, 35, 0, Math.PI * 2); c.stroke(); },
            (c) => { c.beginPath(); c.moveTo(120, 330); c.lineTo(250, 120); c.lineTo(330, 240); c.lineTo(380, 180); c.lineTo(480, 330); c.closePath(); c.stroke(); c.beginPath(); c.arc(470, 110, 35, 0, Math.PI * 2); c.stroke(); },
        ];

        function motivZeichnen(c, idx) {
            c.fillStyle = '#ffffff';
            c.fillRect(0, 0, 600, 400);
            c.strokeStyle = '#111111';
            c.fillStyle = '#111111';
            c.lineWidth = 8;
            c.lineCap = 'round';
            c.lineJoin = 'round';
            MOTIVE[idx % MOTIVE.length](c);
        }

        const vorlage = $('vorlage').getContext('2d');
        let vorlageFuer = -1;

        function leinwandLeeren() {
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, leinwand.width, leinwand.height);
        }
        leinwandLeeren();

        function punkt(ev) {
            const r = leinwand.getBoundingClientRect();
            return { x: (ev.clientX - r.left) * leinwand.width / r.width, y: (ev.clientY - r.top) * leinwand.height / r.height };
        }
        leinwand.addEventListener('pointerdown', (ev) => {
            leinwand.setPointerCapture(ev.pointerId);
            undoStapel.push(ctx.getImageData(0, 0, leinwand.width, leinwand.height));
            if (undoStapel.length > 30) undoStapel.shift();
            zeichnet = true;
            letzterPunkt = punkt(ev);
        });
        leinwand.addEventListener('pointermove', (ev) => {
            if (!zeichnet) return;
            const p = punkt(ev);
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.lineWidth = stiftGroesse;
            ctx.strokeStyle = radierer ? '#ffffff' : eigeneFarbe;
            ctx.beginPath();
            ctx.moveTo(letzterPunkt.x, letzterPunkt.y);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
            letzterPunkt = p;
        });
        const beenden = () => { zeichnet = false; };
        leinwand.addEventListener('pointerup', beenden);
        leinwand.addEventListener('pointercancel', beenden);

        document.querySelectorAll('[data-farbe]').forEach((b) => b.addEventListener('click', () => {
            eigeneFarbe = b.dataset.farbe;
            radierer = false;
            document.querySelectorAll('[data-farbe]').forEach((x) => x.classList.toggle('aktiv', x === b));
            $('radierer').classList.remove('aktiv');
        }));
        document.querySelectorAll('[data-stift]').forEach((b) => b.addEventListener('click', () => { stiftGroesse = Number(b.dataset.stift); }));
        $('radierer').addEventListener('click', () => { radierer = !radierer; $('radierer').classList.toggle('aktiv', radierer); });
        $('rueckgaengig').addEventListener('click', () => { const bild = undoStapel.pop(); if (bild) ctx.putImageData(bild, 0, 0); });
        $('loeschen').addEventListener('click', () => {
            undoStapel.push(ctx.getImageData(0, 0, leinwand.width, leinwand.height));
            leinwandLeeren();
        });

        async function call(action, data) {
            const fd = new FormData();
            fd.append('action', action);
            for (const k in (data || {})) fd.append(k, data[k]);
            const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
            try { return await r.json(); }
            catch (e) { console.error('Speed-Kopie: Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.zu_wenige, zeit: TX.zeit, bild: TX.bild_fehler,
                schon_abgegeben: TX.schon, nicht_dabei: TX.nicht_dabei, eigene: TX.eigene, kopie: TX.kopie_fehler,
                nicht_abstimmung: TX.laeuft };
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
            if (!S || !S.ende_ms || S.phase !== 'malen') return null;
            return Math.max(0, (S.ende_ms - (Date.now() + offset)) / 1000);
        }

        function render() {
            $('infoTitel').textContent = { aus: TX.aus_titel, malen: TX.malen_titel, vote: TX.vote_titel, ende: TX.ende_titel }[S.phase] || '';
            $('infoText').textContent = {
                aus: ME_HOST ? TX.aus_host : TX.aus_text,
                malen: S.ich_dabei ? '' : TX.nicht_dabei_text,
            }[S.phase] || '';
            const rest = restSek();
            $('countdown').textContent = rest !== null ? TX.countdown.replace('{s}', Math.ceil(rest)) : '';

            const zeigeMal = S.phase === 'malen' && S.ich_dabei;
            $('malKarte').style.display = zeigeMal ? '' : 'none';
            if (zeigeMal) renderMalen();

            $('voteKarte').style.display = S.phase === 'vote' ? '' : 'none';
            if (S.phase === 'vote') renderVote();

            $('endeKarte').style.display = S.phase === 'ende' ? '' : 'none';
            if (S.phase === 'ende') renderEnde();

            if (ME_HOST) {
                $('startBtn').disabled = !(S.phase === 'aus' || S.phase === 'ende');
                $('startBtn').textContent = S.phase === 'ende' ? TX.neue_runde : TX.start;
                $('auszaehlBtn').disabled = S.phase !== 'vote';
            }
        }

        function renderMalen() {
            if (vorlageFuer !== S.runde) {
                vorlageFuer = S.runde;
                motivZeichnen(vorlage, S.motiv);
                leinwandLeeren();
                undoStapel = [];
                gemalt = S.runde;
            }
            $('abgebenBtn').disabled = S.abgegeben;
            $('abgebenBtn').textContent = S.abgegeben ? TX.wartet : TX.abgeben;
            $('eigenStatus').textContent = S.abgegeben ? TX.wartet_zahl.replace('{n}', S.abgegebenZahl).replace('{m}', S.teilnehmer) : '';
        }

        function kopieKarte(bild, text, klick) {
            const k = document.createElement('div');
            k.className = 'kopie';
            const img = document.createElement('img');
            img.src = bild;
            img.alt = '';
            k.appendChild(img);
            const t = document.createElement('div');
            t.style.marginTop = '6px';
            t.textContent = text;
            k.appendChild(t);
            if (klick) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn';
                btn.style.marginTop = '6px';
                btn.disabled = !!klick.disabled;
                btn.textContent = klick.label;
                btn.addEventListener('click', klick.fn);
                k.appendChild(btn);
            }
            return k;
        }

        function renderVote() {
            const box = $('galerieVote');
            box.innerHTML = '';
            (S.galerie || []).forEach((e, i) => {
                const eigene = e.token === S.meinEigenerToken;
                const ist = S.meineStimme === e.token;
                box.appendChild(kopieKarte(e.bild, TX.kopie.replace('{n}', String.fromCharCode(65 + i)), {
                    label: ist ? '✔ ' + TX.gewaehlt : TX.waehlen,
                    disabled: eigene,
                    fn: async () => {
                        if (busy) return;
                        busy = true;
                        const r = await call('vote', { token: e.token });
                        busy = false;
                        if (!r.ok) $('hostStatus').textContent = fehlerText(r);
                        refresh();
                    },
                }));
            });
            $('fortschritt').textContent = TX.fortschritt.replace('{n}', S.abgestimmt).replace('{m}', S.teilnehmer);
        }

        function renderEnde() {
            const box = $('galerieEnde');
            box.innerHTML = '';
            (S.galerie || []).forEach((e) => {
                box.appendChild(kopieKarte(e.bild, e.name + ' · ' + TX.stimmen.replace('{n}', e.stimmen)));
            });
            $('siegerText').textContent = S.sieger && S.sieger.length
                ? (S.sieger.length > 1 ? TX.unentschieden : TX.sieger.replace('{name}', S.sieger[0]))
                : TX.keine_stimmen;
        }

        $('abgebenBtn').addEventListener('click', async () => {
            if (busy || !S || S.abgegeben) return;
            const daten = leinwand.toDataURL('image/png');
            if (daten.length > MAX_BILD) {
                $('eigenStatus').textContent = TX.zu_gross;
                return;
            }
            busy = true;
            const r = await call('abgeben', { bild: daten });
            busy = false;
            $('eigenStatus').textContent = r.ok ? TX.wartet : fehlerText(r);
            refresh();
        });
        $('startBtn').addEventListener('click', async () => {
            const r = await call('start');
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
