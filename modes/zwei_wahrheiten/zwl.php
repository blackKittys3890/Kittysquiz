<?php
// Version 1.0
// 2 Wahrheiten, 1 Lüge: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/zwl_lib.php';
zwl_schema(); // Tabellen werden beim Öffnen automatisch angelegt
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'zwei_wahrheiten')")->execute([$code, $me]);
    header('Location: /modes/zwei_wahrheiten/zwl.php?code=' . $code);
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
    <title><?= t('zwl.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 88px 16px 40px; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 16px; margin-bottom: 14px; }
        .titel { font-weight: 700; margin-bottom: 6px; font-size: 1.1rem; }
        .hinweis { opacity: .75; font-size: .95rem; }
        .btn { background: #7b2ff7; color: #fff; border: none; border-radius: 10px; padding: 10px 16px; font-weight: 700; cursor: pointer; }
        .btn:disabled { opacity: .45; cursor: default; }
        input[type=text] { width: 100%; box-sizing: border-box; padding: 10px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2); background: #2c1a52; color: #fff; margin: 4px 0; }
        .luege-wahl { display: flex; gap: 14px; margin: 8px 0; flex-wrap: wrap; }
        .aussage { display: flex; justify-content: space-between; align-items: center; gap: 8px; width: 100%; margin: 6px 0; background: #2c1a52; color: #fff; border: 2px solid transparent; border-radius: 10px; padding: 12px 14px; font-size: 1rem; text-align: left; cursor: pointer; }
        .aussage.gewaehlt { border-color: #ffd166; }
        .aussage.luege { border-color: #ff6ec7; background: #4a1640; }
        .aussage:disabled { cursor: default; opacity: .85; }
        .tag { font-size: .8rem; padding: 3px 8px; border-radius: 8px; background: rgba(255,255,255,0.15); }
        .tag.luege { background: #ff6ec7; color: #1a0f2e; font-weight: 700; }
        .punkt-zeile { display: flex; justify-content: space-between; padding: 4px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .punkt-zeile.eigene { font-weight: 700; }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('zwei_wahrheiten') ?>

    <div class="wrap">
        <h1><?= t('zwl.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte" id="infoKarte">
            <div class="titel" id="infoTitel"></div>
            <div class="hinweis" id="infoText"></div>
        </div>

        <div class="karte" id="eingabeKarte" style="display:none">
            <div class="titel"><?= t('zwl.eingabe_titel') ?></div>
            <div class="hinweis"><?= t('zwl.eingabe_hinweis') ?></div>
            <form id="eingabeForm">
                <input type="text" id="a1" maxlength="120" placeholder="<?= htmlspecialchars(t('zwl.platz_1')) ?>">
                <input type="text" id="a2" maxlength="120" placeholder="<?= htmlspecialchars(t('zwl.platz_2')) ?>">
                <input type="text" id="a3" maxlength="120" placeholder="<?= htmlspecialchars(t('zwl.platz_3')) ?>">
                <div class="hinweis" style="margin-top:8px"><?= t('zwl.luege_frage') ?></div>
                <div class="luege-wahl">
                    <label><input type="radio" name="luege" value="1"> 1</label>
                    <label><input type="radio" name="luege" value="2"> 2</label>
                    <label><input type="radio" name="luege" value="3"> 3</label>
                </div>
                <button class="btn" id="einreichenBtn" type="submit"><?= t('zwl.einreichen') ?></button>
            </form>
            <div class="status" id="eingabeStatus"></div>
        </div>

        <div class="karte" id="aussagenKarte" style="display:none">
            <div id="aussagenListe"></div>
            <div class="hinweis" id="aussagenHinweis" style="margin-top:8px"></div>
        </div>

        <div class="karte" id="ergebnisKarte" style="display:none">
            <div class="titel"><?= t('zwl.ergebnis') ?></div>
            <div id="ergebnisListe"></div>
        </div>

        <div class="karte">
            <div class="titel"><?= t('zwl.punkte') ?></div>
            <div id="punkteListe"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"></button>
                <button class="btn" id="oeffnenBtn" type="button"><?= t('zwl.oeffnen') ?></button>
                <button class="btn" id="auswertenBtn" type="button"><?= t('zwl.auswerten') ?></button>
                <button class="btn" id="abbrechenBtn" type="button"><?= t('zwl.abbrechen') ?></button>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const API = '/modes/zwei_wahrheiten/zwl_api.php?code=' + encodeURIComponent(<?= json_encode($code) ?>);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('zwl.')) ?>;
        const $ = (id) => document.getElementById(id);
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let S = null;
        let busy = false;
        let eingabeGefuellt = false;

        async function call(action, data) {
            const fd = new FormData();
            fd.append('action', action);
            for (const k in (data || {})) fd.append(k, data[k]);
            const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
            try { return await r.json(); }
            catch (e) { console.error('ZWL Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.mindestens, keine_mehr: TX.keine_mehr, nicht_abstimmung: TX.laeuft, nicht_vorstellen: TX.laeuft };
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
            const name = S.erzaehler ? S.erzaehler.name : '';
            // Infokarte
            let titel = TX.warten_titel, text = '';
            if (S.phase === 'eingabe') { titel = TX.eingabe_phase; text = TX.eingereicht_zaehler.replace('{n}', S.eingereicht); }
            if (S.phase === 'vorstellen') {
                titel = S.ich_erzaehler ? TX.du_dran : TX.erzaehlt_titel.replace('{name}', name);
                text = S.ich_erzaehler ? TX.erzaehler_lies : TX.erzaehlt_text.replace('{name}', name);
            }
            if (S.phase === 'abstimmung') { titel = TX.abstimmen_titel; text = S.ich_erzaehler ? TX.warte_auf_stimmen : (S.ich_darf_abstimmen ? TX.abstimmen_text : TX.nur_zuschauen); }
            if (S.phase === 'auswertung') { titel = TX.ergebnis; text = ''; }
            if (S.phase === 'ende') { titel = TX.ende; text = TX.ende_text; }
            $('infoTitel').textContent = titel;
            $('infoText').textContent = text;

            // Eingabe
            $('eingabeKarte').style.display = S.phase === 'eingabe' ? '' : 'none';
            if (S.phase === 'eingabe' && !eingabeGefuellt && S.meine) {
                $('a1').value = S.meine.a1; $('a2').value = S.meine.a2; $('a3').value = S.meine.a3;
                const radio = document.querySelector('input[name=luege][value="' + S.meine.luege + '"]');
                if (radio) radio.checked = true;
                eingabeGefuellt = true;
            }
            $('einreichenBtn').textContent = S.meine ? TX.aktualisieren : TX.einreichen;

            // Aussagen
            const zeigen = S.aussagen !== null && (S.phase === 'vorstellen' || S.phase === 'abstimmung');
            $('aussagenKarte').style.display = zeigen ? '' : 'none';
            if (zeigen) renderAussagen();

            // Ergebnis
            $('ergebnisKarte').style.display = S.phase === 'auswertung' && S.ergebnis.length ? '' : 'none';
            if (S.phase === 'auswertung') renderErgebnis();

            // Punkte
            renderPunkte();

            // Host
            if (ME_HOST) {
                const kannStarten = (S.phase === 'eingabe' || S.phase === 'auswertung') && S.mindestens && S.uebrig > 0;
                $('startBtn').disabled = !kannStarten;
                $('startBtn').textContent = S.runde > 0 ? TX.naechste : TX.spiel_starten;
                $('abbrechenBtn').disabled = S.runde === 0;
                $('oeffnenBtn').disabled = S.phase !== 'vorstellen';
                $('auswertenBtn').disabled = S.phase !== 'abstimmung';
            }
        }

        function renderAussagen() {
            const box = $('aussagenListe');
            box.innerHTML = '';
            const abstimmen = S.phase === 'abstimmung' && S.ich_darf_abstimmen;
            S.aussagen.forEach((text, i) => {
                const nr = i + 1;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'aussage' + (S.meineWahl === nr ? ' gewaehlt' : '');
                btn.disabled = !abstimmen;
                btn.innerHTML = '<span>' + esc(text) + '</span><span class="tag">' + (S.meineWahl === nr ? '✔' : nr) + '</span>';
                btn.addEventListener('click', async () => {
                    if (busy) return;
                    busy = true;
                    const r = await call('vote', { wahl: nr });
                    busy = false;
                    if (!r.ok) $('hostStatus').textContent = fehlerText(r);
                    refresh();
                });
                box.appendChild(btn);
            });
            $('aussagenHinweis').textContent = S.phase === 'abstimmung'
                ? TX.fortschritt.replace('{n}', S.abgestimmt).replace('{m}', S.abstimmende) : '';
        }

        function renderErgebnis() {
            const box = $('ergebnisListe');
            box.innerHTML = '';
            S.ergebnis.forEach((e) => {
                const zeile = document.createElement('div');
                zeile.className = 'aussage' + (e.luege ? ' luege' : '');
                zeile.style.cursor = 'default';
                zeile.innerHTML = '<span>' + esc(e.text) + '</span><span class="tag ' + (e.luege ? 'luege' : '') + '">'
                    + (e.luege ? TX.luege : TX.wahr) + ' · ' + e.stimmen + '</span>';
                box.appendChild(zeile);
            });
        }

        function renderPunkte() {
            const box = $('punkteListe');
            box.innerHTML = '';
            if (!S.punkte.length) {
                const leer = document.createElement('div');
                leer.className = 'hinweis';
                leer.textContent = TX.keine_punkte;
                box.appendChild(leer);
                return;
            }
            S.punkte.forEach((p) => {
                const zeile = document.createElement('div');
                zeile.className = 'punkt-zeile' + (p.eigene ? ' eigene' : '');
                zeile.innerHTML = '<span>' + esc(p.name) + (p.eigene ? ' ' + TX.du : '') + '</span><b>' + p.punkte + '</b>';
                box.appendChild(zeile);
            });
        }

        $('eingabeForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const luege = document.querySelector('input[name=luege]:checked');
            const r = await call('submit', { a1: $('a1').value, a2: $('a2').value, a3: $('a3').value, luege: luege ? luege.value : '' });
            $('eingabeStatus').textContent = r.ok ? TX.gespeichert : fehlerText(r);
            if (r.ok) eingabeGefuellt = false;
            refresh();
        });

        $('startBtn').addEventListener('click', async () => {
            const r = await call('start');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('abbrechenBtn').addEventListener('click', async () => {
            if (!confirm(TX.abbrechen_frage)) return;
            const r = await call('abbrechen');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('oeffnenBtn').addEventListener('click', async () => {
            const r = await call('oeffnen');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('auswertenBtn').addEventListener('click', async () => {
            const r = await call('auswerten');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });

        refresh();
        setInterval(refresh, 1000);
    })();
    </script>
</body>
</html>
