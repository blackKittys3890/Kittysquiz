<?php
// Version 1.0
// Meinungs-Imposter: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/mei_lib.php';
mei_schema();
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'meinungs_imposter')")->execute([$code, $me]);
    header('Location: /modes/meinungs_imposter/mei.php?code=' . $code);
    exit;
}

$room = mei_q('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?', [$code])->fetch();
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
    <title><?= t('mei.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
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
        .skala { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-top: 10px; }
        .skala .btn { padding: 12px 0; }
        .skala .btn.gewaehlt { background: #ffd166; color: #1a0f2e; }
        .zeile { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .gewaehlt-text { color: #ffd166; font-weight: 800; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('meinungs_imposter') ?>

    <div class="wrap">
        <h1><?= t('mei.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="titel" id="infoTitel" style="text-align:center"></div>
            <div class="hinweis" id="infoText" style="text-align:center"></div>
        </div>

        <div class="karte" id="frageKarte" style="display:none">
            <div class="hinweis" style="text-align:center"><?= t('mei.frage_label') ?></div>
            <div class="frage" id="frageText"></div>
        </div>

        <div class="karte" id="bewertKarte" style="display:none">
            <div class="hinweis" id="rollenHinweis"></div>
            <div class="skala" id="skala"></div>
            <div class="status" id="eigenStatus"></div>
        </div>

        <div class="karte" id="abstimmKarte" style="display:none">
            <div class="titel"><?= t('mei.abstimm_titel') ?></div>
            <div class="hinweis" style="margin-bottom:8px"><?= t('mei.abstimm_text') ?></div>
            <div id="zeilen"></div>
            <div class="hinweis" id="fortschritt"></div>
        </div>

        <div class="karte" id="endeKarte" style="display:none">
            <div class="titel"><?= t('mei.ende_titel') ?></div>
            <div id="endeText" style="white-space:pre-line"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"></button>
                <button class="btn" id="abstimmBtn" type="button"><?= t('mei.abstimmung_oeffnen') ?></button>
                <button class="btn" id="auszaehlBtn" type="button"><?= t('mei.auszaehlen') ?></button>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const CODE = <?= json_encode($code) ?>;
        const API = '/modes/meinungs_imposter/mei_api.php?code=' + encodeURIComponent(CODE);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('mei.')) ?>;
        const $ = (id) => document.getElementById(id);
        let S = null;
        let busy = false;
        let skalaGebaut = false;

        async function call(action, data) {
            const fd = new FormData();
            fd.append('action', action);
            for (const k in (data || {})) fd.append(k, data[k]);
            const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
            try { return await r.json(); }
            catch (e) { console.error('Meinungs-Imposter: Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.zu_wenige, nicht_bewerten: TX.laeuft, nicht_abstimmung: TX.laeuft };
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
            $('infoTitel').textContent = { aus: TX.aus_titel, bewerten: TX.bewert_titel, abstimmung: TX.abstimm_titel, ende: TX.ende_titel }[S.phase] || '';
            $('infoText').textContent = {
                aus: ME_HOST ? TX.aus_host : TX.aus_text,
                bewerten: TX.bewert_text,
            }[S.phase] || '';

            $('frageKarte').style.display = S.frage && S.phase !== 'aus' ? '' : 'none';
            if (S.frage) $('frageText').textContent = S.frage.text;

            $('bewertKarte').style.display = S.phase === 'bewerten' ? '' : 'none';
            if (S.phase === 'bewerten') renderBewerten();

            $('abstimmKarte').style.display = S.phase === 'abstimmung' ? '' : 'none';
            if (S.phase === 'abstimmung') renderAbstimmung();

            $('endeKarte').style.display = S.phase === 'ende' ? '' : 'none';
            if (S.phase === 'ende') renderEnde();

            if (ME_HOST) {
                $('startBtn').disabled = !(S.phase === 'aus' || S.phase === 'ende');
                $('startBtn').textContent = S.phase === 'ende' ? TX.neue_runde : TX.start;
                $('abstimmBtn').disabled = S.phase !== 'bewerten';
                $('auszaehlBtn').disabled = S.phase !== 'abstimmung';
            }
        }

        function baueSkala() {
            const box = $('skala');
            box.innerHTML = '';
            for (let i = 1; i <= 10; i++) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn';
                btn.textContent = String(i);
                btn.dataset.wert = String(i);
                btn.addEventListener('click', async () => {
                    if (busy) return;
                    busy = true;
                    const r = await call('bewerten', { wert: i });
                    busy = false;
                    $('eigenStatus').textContent = r.ok ? TX.gespeichert : fehlerText(r);
                    refresh();
                });
                box.appendChild(btn);
            }
            skalaGebaut = true;
        }

        function renderBewerten() {
            if (!skalaGebaut) baueSkala();
            let hinweis = '';
            if (S.ich_imposter) hinweis = TX.imp_hinweis;
            else if (S.haltung) hinweis = TX.crew_hinweis.replace('{stanz}', S.haltung.stanz).replace('{wert}', S.haltung.wert);
            $('rollenHinweis').textContent = hinweis;
            document.querySelectorAll('#skala .btn').forEach((b) => {
                b.classList.toggle('gewaehlt', S.meinWert !== null && Number(b.dataset.wert) === S.meinWert);
            });
            $('eigenStatus').textContent = S.meinWert !== null ? TX.gespeichert : '';
        }

        function renderAbstimmung() {
            const box = $('zeilen');
            box.innerHTML = '';
            const eigeneId = (S.spieler.find((p) => p.eigene) || {}).id;
            S.liste.forEach((e) => {
                const zeile = document.createElement('div');
                zeile.className = 'zeile';
                const links = document.createElement('div');
                links.textContent = e.name + ': ' + (e.wert === null ? '–' : e.wert + '/10') + (e.id === eigeneId ? ' ' + TX.du : '');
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
            let text = S.frage && S.frage.stanz ? TX.haltung_war.replace('{stanz}', S.frage.stanz) + '\n' : '';
            if (S.gewinner === 'weiter') {
                text += TX.weiter_text.replace('{name}', S.gefangen || '');
            } else {
                text += TX.imposter_war.replace('{namen}', S.aufloesung.join(', ')) + '\n';
                text += S.gewinner === 'crew' ? TX.crew_gewinnt : TX.imposter_gewinnt;
                if (S.gefangen) text += '\n' + TX.gefangen.replace('{name}', S.gefangen);
            }
            $('endeText').textContent = text;
        }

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
