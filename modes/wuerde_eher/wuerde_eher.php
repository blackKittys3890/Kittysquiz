<?php
// Version 1.0
// Wer würde eher…?: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/we_lib.php';
we_schema(); // Tabellen werden beim Öffnen automatisch angelegt
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'wuerde_eher')")->execute([$code, $me]);
    header('Location: /modes/wuerde_eher/wuerde_eher.php?code=' . $code);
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

// Modus wechseln (nur Host). Muss vor der HTML-Ausgabe stehen.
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
    <title><?= t('we.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 88px 16px 40px; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 16px; margin-bottom: 14px; }
        .frage { font-size: 1.35rem; font-weight: 700; line-height: 1.35; }
        .hinweis { opacity: .75; font-size: .95rem; }
        .btn { background: #7b2ff7; color: #fff; border: none; border-radius: 10px; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        .btn:disabled { opacity: .45; cursor: default; }
        .btn.klein { padding: 6px 12px; font-size: .9rem; }
        .ziel { display: flex; justify-content: space-between; align-items: center; gap: 8px; width: 100%; margin: 6px 0; background: #2c1a52; color: #fff; border: 2px solid transparent; border-radius: 10px; padding: 12px 14px; font-size: 1rem; cursor: pointer; }
        .ziel.gewaehlt { border-color: #ffd166; }
        .ziel:disabled { cursor: default; opacity: .75; }
        .balken { margin: 8px 0; }
        .balken .kopf { display: flex; justify-content: space-between; font-weight: 600; }
        .balken .spur { height: 14px; background: rgba(255,255,255,0.1); border-radius: 8px; overflow: hidden; margin-top: 4px; }
        .balken .fuell { height: 100%; background: linear-gradient(90deg, #7b2ff7, #ff6ec7); transition: width .6s ease; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('wuerde_eher') ?>

    <div class="wrap">
        <h1><?= t('we.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="hinweis" id="rundeInfo"></div>
            <div class="frage" id="frageText"><?= t('we.leer') ?></div>
            <div class="hinweis" id="abstimmHinweis" style="margin-top:8px"></div>
        </div>

        <div class="karte" id="abstimmKarte" style="display:none">
            <div id="zielListe"></div>
            <div class="hinweis" id="fortschritt" style="margin-top:8px"></div>
        </div>

        <div class="karte" id="ergebnisKarte" style="display:none">
            <div style="font-weight:700; margin-bottom:6px"><?= t('we.ergebnis') ?></div>
            <div id="balkenListe"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"><?= t('we.starten') ?></button>
                <button class="btn" id="auswertenBtn" type="button"><?= t('we.auswerten') ?></button>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const API = '/modes/wuerde_eher/we_api.php?code=' + encodeURIComponent(<?= json_encode($code) ?>);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('we.')) ?>;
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
            catch (e) { console.error('WE Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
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
            $('rundeInfo').textContent = S.runde > 0 ? (TX.runde || 'Runde') + ' ' + S.runde : '';
            // Frage
            if (S.frage) {
                $('frageText').textContent = (TX.prefix || 'Wer würde eher …') + ' ' + S.frage;
            } else {
                $('frageText').textContent = TX.leer;
            }
            $('abstimmHinweis').textContent = S.phase === 'abstimmung' && S.ich_darf_abstimmen ? TX.abstimmen_hinweis : '';
            if (!S.mindestens) $('abstimmHinweis').textContent = TX.mindestens;

            // Abstimmung
            const abstimmen = S.phase === 'abstimmung';
            $('abstimmKarte').style.display = abstimmen ? '' : 'none';
            if (abstimmen) renderZiele();

            // Ergebnis
            $('ergebnisKarte').style.display = S.phase === 'auswertung' ? '' : 'none';
            if (S.phase === 'auswertung') renderErgebnis();

            // Host-Knöpfe
            if (ME_HOST) {
                $('startBtn').disabled = !(S.phase === 'frage' || S.phase === 'auswertung') || !S.mindestens;
                $('startBtn').textContent = S.frage ? TX.weiter : TX.starten;
                $('auswertenBtn').disabled = S.phase !== 'abstimmung';
            }
        }

        function renderZiele() {
            const box = $('zielListe');
            box.innerHTML = '';
            S.spieler.forEach((p) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'ziel' + (S.meineStimme === p.id ? ' gewaehlt' : '');
                const darfWaehlen = S.ich_darf_abstimmen;
                btn.disabled = !darfWaehlen;
                btn.innerHTML = '<span>' + esc(p.name) + (p.eigene ? ' ' + TX.du : '') + '</span><span>' + (S.meineStimme === p.id ? '✔' : '') + '</span>';
                btn.addEventListener('click', async () => {
                    if (busy) return;
                    busy = true;
                    const r = await call('vote', { ziel: p.id });
                    busy = false;
                    if (!r.ok) $('hostStatus').textContent = r.error === 'nicht_abstimmung' ? TX.laeuft : (TX.fehler || 'Fehler') + ': ' + (r.error || '?');
                    refresh();
                });
                box.appendChild(btn);
            });
            $('fortschritt').textContent = TX.fortschritt.replace('{n}', S.abgestimmt).replace('{m}', S.abstimmende);
        }

        function renderErgebnis() {
            const box = $('balkenListe');
            box.innerHTML = '';
            S.ergebnis.forEach((e) => {
                const zeile = document.createElement('div');
                zeile.className = 'balken';
                zeile.innerHTML = '<div class="kopf"><span>' + esc(e.name) + '</span><span>' + e.stimmen + ' · ' + e.prozent + ' %</span></div>'
                    + '<div class="spur"><div class="fuell" style="width:' + e.prozent + '%"></div></div>';
                box.appendChild(zeile);
            });
        }

        if ($('startBtn')) {
            $('startBtn').addEventListener('click', async () => {
                const r = await call('start');
                $('hostStatus').textContent = r.ok ? '' : (r.error === 'zu_wenige' ? TX.mindestens : (r.error === 'running' ? TX.laeuft : (TX.fehler || 'Fehler') + ': ' + (r.error || '?')));
                refresh();
            });
        }
        if ($('auswertenBtn')) {
            $('auswertenBtn').addEventListener('click', async () => {
                const r = await call('auswerten');
                if (!r.ok) $('hostStatus').textContent = (TX.fehler || 'Fehler') + ': ' + (r.error || '?');
                refresh();
            });
        }

        refresh();
        setInterval(refresh, 1000);
    })();
    </script>
</body>
</html>
