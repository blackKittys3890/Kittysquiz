<?php
// Version 1.1
// Schätz-Imposter: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/sch_lib.php';
sch_schema();
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'schaetz_imposter')")->execute([$code, $me]);
    header('Location: /modes/schaetz_imposter/sch.php?code=' . $code);
    exit;
}

$room = sch_q('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?', [$code])->fetch();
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
    <title><?= t('sch.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 88px 16px 40px; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 16px; margin-bottom: 14px; }
        .titel { font-weight: 700; font-size: 1.1rem; margin-bottom: 6px; }
        .hinweis { opacity: .75; font-size: .95rem; }
        .frage { font-size: 1.3rem; font-weight: 800; color: #ffd166; text-align: center; }
        .btn { background: #7b2ff7; color: #fff; border: none; border-radius: 10px; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        .btn:disabled { opacity: .45; cursor: default; }
        .btn.gross { width: 100%; padding: 14px; font-size: 1.1rem; }
        .feld input { width: 100%; box-sizing: border-box; padding: 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2); background: #2c1a52; color: #fff; font-size: 1.2rem; }
        .zeile { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .gewaehlt { color: #ffd166; font-weight: 800; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('schaetz_imposter') ?>

    <div class="wrap">
        <h1><?= t('sch.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="titel" id="infoTitel" style="text-align:center"></div>
            <div class="hinweis" id="infoText" style="text-align:center"></div>
        </div>

        <div class="karte" id="frageKarte" style="display:none">
            <div class="hinweis" style="text-align:center"><?= t('sch.frage_label') ?></div>
            <div class="frage" id="frageText"></div>
        </div>

        <div class="karte" id="schaetzKarte" style="display:none">
            <div class="hinweis" id="rollenHinweis" style="margin-bottom:10px"></div>
            <div class="feld"><input id="zahlFeld" type="text" inputmode="decimal" placeholder="?"></div>
            <button class="btn gross" id="speichernBtn" type="button" style="margin-top:10px"><?= t('sch.speichern') ?></button>
            <div class="status" id="eigenStatus"></div>
        </div>

        <div class="karte" id="abstimmKarte" style="display:none">
            <div class="titel"><?= t('sch.abstimm_titel') ?></div>
            <div class="hinweis" style="margin-bottom:8px"><?= t('sch.abstimm_text') ?></div>
            <div id="zeilen"></div>
            <div class="hinweis" id="fortschritt"></div>
        </div>

        <div class="karte" id="endeKarte" style="display:none">
            <div class="titel"><?= t('sch.ende_titel') ?></div>
            <div id="endeText" style="white-space:pre-line"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"></button>
                <button class="btn" id="abstimmBtn" type="button"><?= t('sch.abstimmung_oeffnen') ?></button>
                <button class="btn" id="auszaehlBtn" type="button"><?= t('sch.auszaehlen') ?></button>
            </div>
            <div style="margin-top:10px">
                <label for="varianteSel" style="font-weight:700"><?= t('sch.variante') ?></label>
                <select id="varianteSel" class="input" style="margin-top:4px; width:100%">
                    <option value="1"><?= t('sch.variante_1') ?></option>
                    <option value="2"><?= t('sch.variante_2') ?></option>
                </select>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const CODE = <?= json_encode($code) ?>;
        const API = '/modes/schaetz_imposter/sch_api.php?code=' + encodeURIComponent(CODE);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('sch.')) ?>;
        const $ = (id) => document.getElementById(id);
        let S = null;
        let offset = 0;
        let busy = false;

        const zahlText = (z) => (z === null ? '–' : String(Math.round(z * 100) / 100).replace('.', ','));

        async function call(action, data) {
            const fd = new FormData();
            fd.append('action', action);
            for (const k in (data || {})) fd.append(k, data[k]);
            const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
            try { return await r.json(); }
            catch (e) { console.error('Schätz-Imposter: Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.zu_wenige, zahl: TX.zahl_fehler,
                nicht_schaetzen: TX.laeuft, nicht_abstimmung: TX.laeuft };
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

        function render() {
            const titel = { aus: TX.aus_titel, schaetzen: TX.schaetz_titel, abstimmung: TX.abstimm_titel, ende: TX.ende_titel }[S.phase] || '';
            $('infoTitel').textContent = titel;
            $('infoText').textContent = {
                aus: ME_HOST ? TX.aus_host : TX.aus_text,
                schaetzen: TX.schaetz_text,
                abstimmung: '',
                ende: '',
            }[S.phase] || '';

            $('frageKarte').style.display = S.frage && S.phase !== 'aus' ? '' : 'none';
            if (S.frage) $('frageText').textContent = S.frage.text;

            $('schaetzKarte').style.display = S.phase === 'schaetzen' ? '' : 'none';
            if (S.phase === 'schaetzen') renderSchaetzen();

            $('abstimmKarte').style.display = S.phase === 'abstimmung' ? '' : 'none';
            if (S.phase === 'abstimmung') renderAbstimmung();

            $('endeKarte').style.display = S.phase === 'ende' ? '' : 'none';
            if (S.phase === 'ende') renderEnde();

            if (ME_HOST) {
                $('startBtn').disabled = !(S.phase === 'aus' || S.phase === 'ende');
                $('startBtn').textContent = S.phase === 'ende' ? TX.neue_runde : TX.start;
                $('abstimmBtn').disabled = S.phase !== 'schaetzen';
                $('varianteSel').value = String(S.variante || 1);
                $('varianteSel').disabled = !(S.phase === 'aus' || S.phase === 'ende');
                $('auszaehlBtn').disabled = S.phase !== 'abstimmung';
            }
        }

        function renderSchaetzen() {
            let hinweis = '';
            if (S.ich_imposter) hinweis = S.frage && S.frage.andere ? TX.imp_hinweis_andere : TX.imp_hinweis;
            else if (S.loesung !== null) hinweis = TX.crew_hinweis.replace('{zahl}', zahlText(S.loesung)).replace('{einheit}', S.frage.einheit).trim();
            else if (S.bereich) hinweis = TX.crew_bereich.replace('{von}', zahlText(S.bereich.von)).replace('{bis}', zahlText(S.bereich.bis)).replace('{einheit}', S.frage.einheit).trim();
            $('rollenHinweis').textContent = hinweis;
            const feld = $('zahlFeld');
            if (document.activeElement !== feld && feld.value === '' && S.meineZahl !== null) feld.value = zahlText(S.meineZahl);
            $('speichernBtn').disabled = false;
            $('eigenStatus').textContent = S.meineZahl !== null ? TX.gespeichert : '';
        }

        function renderAbstimmung() {
            const box = $('zeilen');
            box.innerHTML = '';
            S.liste.forEach((e) => {
                const zeile = document.createElement('div');
                zeile.className = 'zeile';
                const links = document.createElement('div');
                links.textContent = e.name + ': ' + zahlText(e.zahl) + (S.frage && S.frage.einheit ? ' ' + S.frage.einheit : '') + (e.id === S.spieler.find(p => p.eigene)?.id ? ' ' + TX.du : '');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn';
                const eigene = e.id === S.spieler.find(p => p.eigene)?.id;
                btn.disabled = eigene;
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
            const loes = S.frage ? TX.loesung.replace('{zahl}', zahlText(S.loesung)).replace('{einheit}', S.frage.einheit).trim() : '';
            let text = loes + '\n';
            if (S.frage2) text += TX.andere_loesung.replace('{text}', S.frage2.text).replace('{zahl}', zahlText(S.frage2.loesung)).replace('{einheit}', S.frage2.einheit).trim() + '\n';
            text += TX.imposter_war.replace('{namen}', S.aufloesung.join(', ')) + '\n';
            text += S.gewinner === 'crew' ? TX.crew_gewinnt : TX.imposter_gewinnt;
            if (S.gefangen) text += '\n' + TX.gefangen.replace('{name}', S.gefangen);
            $('endeText').textContent = text;
        }

        $('speichernBtn').addEventListener('click', async () => {
            const r = await call('schaetzen', { zahl: $('zahlFeld').value });
            $('eigenStatus').textContent = r.ok ? TX.gespeichert : fehlerText(r);
            if (!r.ok) return;
            refresh();
        });
        $('startBtn').addEventListener('click', async () => {
            const r = await call('start');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            $('zahlFeld').value = '';
            refresh();
        });
        $('abstimmBtn').addEventListener('click', async () => {
            const r = await call('abstimmung');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('varianteSel').addEventListener('change', async () => {
            const r = await call('variante', { variante: $('varianteSel').value });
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
