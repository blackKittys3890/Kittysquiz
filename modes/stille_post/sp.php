<?php
// Version 1.0
// Stille Post Extrem: Raum-Seite (Unter-Modus Klassisch). Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/sp_lib.php';
sp_schema();
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'stille_post')")->execute([$code, $me]);
    header('Location: /modes/stille_post/sp.php?code=' . $code);
    exit;
}

$room = sp_q('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?', [$code])->fetch();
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
    <title><?= t('sp.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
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
        .feld input { width: 100%; box-sizing: border-box; padding: 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2); background: #2c1a52; color: #fff; font-size: 1.1rem; }
        .werkzeug { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 8px; }
        .farbe { width: 30px; height: 30px; border-radius: 50%; border: 2px solid #fff; cursor: pointer; padding: 0; }
        .farbe.aktiv { box-shadow: 0 0 0 3px #ffd166; }
        #leinwand { width: 100%; background: #fff; border-radius: 10px; touch-action: none; display: block; aspect-ratio: 3 / 2; }
        .vorher { max-width: 100%; border-radius: 10px; background: #fff; display: block; }
        .kette { margin-bottom: 18px; }
        .schritt { padding: 6px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .schritt img { max-width: 100%; border-radius: 8px; margin-top: 4px; background: #fff; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('stille_post') ?>

    <div class="wrap">
        <h1><?= t('sp.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="titel" id="infoTitel" style="text-align:center"></div>
            <div class="hinweis" id="infoText" style="text-align:center"></div>
            <div class="titel" id="countdown" style="text-align:center; color:#ff6ec7"></div>
        </div>

        <div class="karte" id="aufgabeKarte" style="display:none">
            <div class="hinweis" id="aufgabeHinweis" style="margin-bottom:8px"></div>
            <img class="vorher" id="vorherBild" alt="" style="display:none">
            <div id="vorherText" class="titel" style="display:none; text-align:center"></div>

            <div id="textEingabe" style="display:none">
                <div class="feld"><input id="textFeld" type="text" maxlength="60"></div>
            </div>

            <div id="zeichnen" style="display:none">
                <div class="werkzeug">
                    <button class="farbe" type="button" data-farbe="#111111" style="background:#111111"></button>
                    <button class="farbe" type="button" data-farbe="#e63946" style="background:#e63946"></button>
                    <button class="farbe" type="button" data-farbe="#2a9d8f" style="background:#2a9d8f"></button>
                    <button class="farbe" type="button" data-farbe="#457b9d" style="background:#457b9d"></button>
                    <button class="farbe" type="button" data-farbe="#f4a261" style="background:#f4a261"></button>
                    <button class="btn" type="button" id="radierer"><?= t('sp.radierer') ?></button>
                    <button class="btn" type="button" data-stift="3">●</button>
                    <button class="btn" type="button" data-stift="8">●●</button>
                    <button class="btn" type="button" data-stift="16">●●●</button>
                    <button class="btn" type="button" id="rueckgaengig"><?= t('sp.rueckgaengig') ?></button>
                    <button class="btn" type="button" id="loeschen"><?= t('sp.loeschen') ?></button>
                </div>
                <canvas id="leinwand" width="600" height="400"></canvas>
            </div>

            <button class="btn gross" id="abgebenBtn" type="button"><?= t('sp.abgeben') ?></button>
            <div class="status" id="eigenStatus"></div>
        </div>

        <div class="karte" id="endeKarte" style="display:none">
            <div class="titel"><?= t('sp.ende_titel') ?></div>
            <div id="ketten"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <button class="btn" id="startBtn" type="button"></button>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const CODE = <?= json_encode($code) ?>;
        const API = '/modes/stille_post/sp_api.php?code=' + encodeURIComponent(CODE);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('sp.')) ?>;
        const $ = (id) => document.getElementById(id);
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const MAX_BILD = 400000;
        let S = null;
        let offset = 0;
        let busy = false;
        let gebautSchritt = -1;
        let eigeneFarbe = '#111111';
        let stiftGroesse = 8;
        let radierer = false;
        let zeichnet = false;
        let letzterPunkt = null;
        let undoStapel = [];
        const leinwand = $('leinwand');
        const ctx = leinwand.getContext('2d');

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
        document.querySelectorAll('[data-stift]').forEach((b) => b.addEventListener('click', () => {
            stiftGroesse = Number(b.dataset.stift);
        }));
        $('radierer').addEventListener('click', () => {
            radierer = !radierer;
            $('radierer').classList.toggle('aktiv', radierer);
        });
        $('rueckgaengig').addEventListener('click', () => {
            const bild = undoStapel.pop();
            if (bild) ctx.putImageData(bild, 0, 0);
        });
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
            catch (e) { console.error('Stille Post: Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.zu_wenige, text: TX.text_fehler, bild: TX.bild_fehler,
                schon_abgegeben: TX.schon, nicht_laufend: TX.laeuft, nicht_dabei: TX.nicht_dabei };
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
            if (!S || !S.ende_ms || S.phase !== 'laufen') return null;
            return Math.max(0, (S.ende_ms - (Date.now() + offset)) / 1000);
        }

        function render() {
            $('infoTitel').textContent = { aus: TX.aus_titel, laufen: TX.schritt_titel.replace('{n}', S.schritt + 1).replace('{m}', S.schritte), ende: TX.ende_titel }[S.phase] || '';
            $('infoText').textContent = {
                aus: ME_HOST ? TX.aus_host : TX.aus_text,
                laufen: S.ich_dabei ? '' : TX.nicht_dabei,
            }[S.phase] || '';
            const rest = restSek();
            $('countdown').textContent = rest !== null ? TX.countdown.replace('{s}', Math.ceil(rest)) : '';

            const zeigeAufgabe = S.phase === 'laufen' && S.ich_dabei;
            $('aufgabeKarte').style.display = zeigeAufgabe ? '' : 'none';
            if (zeigeAufgabe) renderAufgabe();

            $('endeKarte').style.display = S.phase === 'ende' ? '' : 'none';
            if (S.phase === 'ende') renderEnde();

            if (ME_HOST) {
                $('startBtn').disabled = !(S.phase === 'aus' || S.phase === 'ende');
                $('startBtn').textContent = S.phase === 'ende' ? TX.neue_runde : TX.start;
            }
        }

        function renderAufgabe() {
            const typ = S.typ;
            const hinweis = { wort: TX.aufgabe_wort, bild: TX.aufgabe_bild, text: TX.aufgabe_text }[typ];
            $('aufgabeHinweis').textContent = hinweis;

            $('vorherBild').style.display = 'none';
            $('vorherText').style.display = 'none';
            if (typ === 'bild' && S.vorher !== null) {
                $('vorherText').style.display = '';
                $('vorherText').textContent = '„' + S.vorher + '“';
            }
            if (typ === 'text' && S.vorher) {
                $('vorherBild').src = S.vorher;
                $('vorherBild').style.display = '';
            }

            $('textEingabe').style.display = typ === 'bild' ? 'none' : '';
            $('zeichnen').style.display = typ === 'bild' ? '' : 'none';

            if (gebautSchritt !== S.schritt) {
                gebautSchritt = S.schritt;
                leinwandLeeren();
                undoStapel = [];
                $('textFeld').value = '';
            }
            $('abgebenBtn').disabled = S.abgegeben;
            $('abgebenBtn').textContent = S.abgegeben ? TX.wartet : TX.abgeben;
            $('eigenStatus').textContent = S.abgegeben ? TX.wartet_zahl.replace('{n}', S.abgegebenZahl).replace('{m}', S.schritte) : '';
        }

        function renderEnde() {
            const box = $('ketten');
            box.innerHTML = '';
            (S.ketten || []).forEach((kette, i) => {
                const k = document.createElement('div');
                k.className = 'kette';
                const titel = document.createElement('div');
                titel.className = 'titel';
                titel.textContent = TX.kette.replace('{n}', i + 1);
                k.appendChild(titel);
                kette.forEach((s) => {
                    const z = document.createElement('div');
                    z.className = 'schritt';
                    const kopf = document.createElement('div');
                    kopf.className = 'hinweis';
                    kopf.textContent = s.autor + ' · ' + TX['typ_' + s.typ];
                    z.appendChild(kopf);
                    if (s.typ === 'bild') {
                        if (s.inhalt) {
                            const img = document.createElement('img');
                            img.src = s.inhalt;
                            img.alt = '';
                            z.appendChild(img);
                        } else {
                            z.append(TX.leer);
                        }
                    } else {
                        const t = document.createElement('div');
                        t.textContent = s.inhalt || TX.leer;
                        z.appendChild(t);
                    }
                    k.appendChild(z);
                });
                box.appendChild(k);
            });
        }

        $('abgebenBtn').addEventListener('click', async () => {
            if (busy || !S || S.abgegeben) return;
            busy = true;
            let r;
            if (S.typ === 'bild') {
                const daten = leinwand.toDataURL('image/png');
                if (daten.length > MAX_BILD) {
                    $('eigenStatus').textContent = TX.zu_gross;
                    busy = false;
                    return;
                }
                r = await call('abgeben', { inhalt: daten });
            } else {
                r = await call('abgeben', { inhalt: $('textFeld').value });
            }
            busy = false;
            $('eigenStatus').textContent = r.ok ? TX.wartet : fehlerText(r);
            refresh();
        });
        $('startBtn').addEventListener('click', async () => {
            const r = await call('start');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });

        refresh();
        setInterval(refresh, 1000);
    })();
    </script>
</body>
</html>
