<?php
// Version 1.0
// Imposter-Wortspiel: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/imp_lib.php';
imp_schema(); // Tabellen werden beim Öffnen automatisch angelegt
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'imposter')")->execute([$code, $me]);
    header('Location: /modes/imposter/imp.php?code=' . $code);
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
    <title><?= t('imp.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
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
        .btn.gross { width: 100%; padding: 16px; font-size: 1.1rem; }
        input[type=text] { width: 100%; box-sizing: border-box; padding: 10px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2); background: #2c1a52; color: #fff; margin: 6px 0; }
        .karten-flip { perspective: 800px; }
        .karte-inhalt { min-height: 150px; border-radius: 16px; display: flex; align-items: center; justify-content: center; text-align: center; padding: 20px; font-size: 1.4rem; font-weight: 800; transition: transform .5s; transform-style: preserve-3d; cursor: pointer; background: linear-gradient(135deg, #3b2a6b, #7b2ff7); }
        .karte-inhalt.offen { background: linear-gradient(135deg, #1e5b4a, #20c997); }
        .karte-inhalt.imposter { background: linear-gradient(135deg, #7a1040, #ff6ec7); }
        .ziel { display: flex; justify-content: space-between; width: 100%; margin: 6px 0; background: #2c1a52; color: #fff; border: 2px solid transparent; border-radius: 10px; padding: 12px 14px; font-size: 1rem; cursor: pointer; }
        .ziel.gewaehlt { border-color: #ffd166; }
        .ziel:disabled { cursor: default; opacity: .75; }
        .reihe { padding: 6px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .status { min-height: 1.2em; margin-top: 8px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('imposter') ?>

    <div class="wrap">
        <h1><?= t('imp.titel') ?></h1>
        <div class="hinweis"><?= t('slf.raum') ?> <b><?= $codeEsc ?></b></div>

        <div class="karte">
            <div class="titel" id="infoTitel"></div>
            <div class="hinweis" id="infoText"></div>
        </div>

        <div class="karte" id="rolleKarte" style="display:none">
            <div class="karten-flip">
                <div class="karte-inhalt" id="karteInhalt"></div>
            </div>
            <div class="hinweis" style="margin-top:8px"><?= t('imp.karte_hinweis') ?></div>
        </div>

        <div class="karte" id="sprecherKarte" style="display:none">
            <div class="titel"><?= t('imp.reihenfolge') ?></div>
            <div id="sprecherListe"></div>
        </div>

        <div class="karte" id="abstimmKarte" style="display:none">
            <div class="titel"><?= t('imp.abstimmen') ?></div>
            <div id="zielListe"></div>
            <div class="hinweis" id="fortschritt" style="margin-top:8px"></div>
        </div>

        <div class="karte" id="tippKarte" style="display:none">
            <div class="titel" id="tippTitel"></div>
            <form id="tippForm" style="display:none">
                <input type="text" id="tippText" maxlength="60" placeholder="<?= htmlspecialchars(t('imp.tipp_platz')) ?>">
                <button class="btn" type="submit"><?= t('imp.tipp_senden') ?></button>
            </form>
        </div>

        <div class="karte" id="endeKarte" style="display:none">
            <div class="titel"><?= t('imp.aufloesung') ?></div>
            <div id="endeText"></div>
        </div>

        <div class="karte" id="hostKarte" style="display:<?= $isHost ? '' : 'none' ?>">
            <div style="display:flex; gap:8px; flex-wrap:wrap">
                <button class="btn" id="startBtn" type="button"></button>
                <button class="btn" id="weiterBtn" type="button"><?= t('imp.weiter') ?></button>
                <button class="btn" id="abstimmBtn" type="button"><?= t('imp.abstimmung_oeffnen') ?></button>
                <button class="btn" id="auszaehlBtn" type="button"><?= t('imp.auszaehlen') ?></button>
            </div>
            <div class="status" id="hostStatus"></div>
        </div>
    </div>

    <script>
    (() => {
        const API = '/modes/imposter/imp_api.php?code=' + encodeURIComponent(<?= json_encode($code) ?>);
        const ME_HOST = <?= json_encode($isHost) ?>;
        const TX = <?= json_encode(t_gruppe('imp.')) ?>;
        const $ = (id) => document.getElementById(id);
        const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let S = null;
        let aufgedeckt = false;
        let aufgedecktRunde = -1;
        let busy = false;

        async function call(action, data) {
            const fd = new FormData();
            fd.append('action', action);
            for (const k in (data || {})) fd.append(k, data[k]);
            const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
            try { return await r.json(); }
            catch (e) { console.error('IMP Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
        }

        function fehlerText(r) {
            const map = { running: TX.laeuft, zu_wenige: TX.zu_wenige, nicht_sprecher: TX.laeuft, nicht_abstimmung: TX.laeuft, nicht_tipp: TX.laeuft, nicht_gefangen: TX.nicht_gefangen, leer: TX.leer };
            return map[r.error] || (TX.fehler + ': ' + (r.error || '?'));
        }

        async function refresh() {
            try {
                const r = await fetch(API + '&action=state', { credentials: 'same-origin' });
                const d = await r.json();
                if (d.ok === false) return;
                if (d.runde !== aufgedecktRunde) { aufgedeckt = false; aufgedecktRunde = d.runde; }
                S = d;
                render();
            } catch (e) { /* Netzfehler: nächster Versuch */ }
        }

        function render() {
            const phase = S.phase;
            const titel = {
                aus: TX.aus_titel,
                rolle: TX.rolle_titel,
                sprecher: TX.sprecher_titel,
                abstimmung: TX.abstimm_titel,
                tipp: S.ich_gefangen ? TX.tipp_du : TX.tipp_andere,
                ende: TX.ende_titel,
            }[phase] || '';
            $('infoTitel').textContent = titel;
            $('infoText').textContent = {
                aus: ME_HOST ? TX.aus_host : TX.aus_text,
                rolle: TX.rolle_text,
                sprecher: TX.sprecher_text,
                abstimmung: TX.abstimm_text,
                tipp: '',
                ende: '',
            }[phase] || '';

            // Rolle: Karte zum Aufdecken
            $('rolleKarte').style.display = phase === 'rolle' ? '' : 'none';
            if (phase === 'rolle') renderKarte();

            $('sprecherKarte').style.display = phase === 'sprecher' ? '' : 'none';
            if (phase === 'sprecher') {
                const box = $('sprecherListe');
                box.innerHTML = '';
                S.sprecher.forEach((p, i) => {
                    const z = document.createElement('div');
                    z.className = 'reihe';
                    z.textContent = (i + 1) + '. ' + p.name + (p.eigene ? ' ' + TX.du : '');
                    box.appendChild(z);
                });
            }

            $('abstimmKarte').style.display = phase === 'abstimmung' ? '' : 'none';
            if (phase === 'abstimmung') renderZiele();

            // Tipp
            const tippZeigen = phase === 'tipp';
            $('tippKarte').style.display = tippZeigen ? '' : 'none';
            $('tippForm').style.display = S.ich_gefangen ? '' : 'none';
            $('tippTitel').textContent = S.ich_gefangen ? TX.tipp_du : TX.tipp_andere.replace('{name}', S.gefangen ? S.gefangen.name : '');

            // Ende
            $('endeKarte').style.display = phase === 'ende' ? '' : 'none';
            if (phase === 'ende') renderEnde();

            if (ME_HOST) {
                $('startBtn').disabled = !(phase === 'aus' || phase === 'ende');
                $('startBtn').textContent = phase === 'ende' ? TX.neue_runde : TX.start;
                $('weiterBtn').disabled = phase !== 'rolle';
                $('abstimmBtn').disabled = phase !== 'sprecher';
                $('auszaehlBtn').disabled = phase !== 'abstimmung';
            }
        }

        function renderKarte() {
            const el = $('karteInhalt');
            el.className = 'karte-inhalt' + (aufgedeckt ? (S.ich_imposter ? ' imposter' : ' offen') : '');
            if (!S.darf_sehen) {
                el.textContent = TX.nicht_dabei;
                el.onclick = null;
                return;
            }
            if (!aufgedeckt) {
                el.textContent = TX.tippen;
                el.onclick = () => { aufgedeckt = true; renderKarte(); };
                return;
            }
            el.onclick = null;
            if (S.ich_imposter) {
                el.innerHTML = '<div>' + esc(TX.du_imposter) + '<br><span class="hinweis">' + esc(TX.kategorie) + ': ' + esc(S.kategorie || '') + '</span></div>';
            } else {
                el.innerHTML = '<div>' + esc(S.wort || '') + '<br><span class="hinweis">' + esc(S.kategorie || '') + '</span></div>';
            }
        }

        function renderZiele() {
            const box = $('zielListe');
            box.innerHTML = '';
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
                box.appendChild(btn);
            });
            $('fortschritt').textContent = TX.fortschritt.replace('{n}', S.abgestimmt).replace('{m}', S.abstimmende);
        }

        function renderEnde() {
            const imp = (S.aufloesung || []).map((i) => i.name).join(', ');
            let text = TX.wort_war.replace('{wort}', S.wort_aufgeloest || '') + ' (' + (S.kategorie_aufgeloest || '') + ')\n'
                + TX.imposter_war.replace('{namen}', imp);
            if (S.gewinner === 'crew') text += '\n' + TX.crew_gewinnt;
            else text += '\n' + TX.imposter_gewinnt;
            if (S.tipp) text += '\n' + TX.getippt.replace('{tipp}', S.tipp);
            $('endeText').textContent = text;
        }

        $('karteInhalt').addEventListener('click', () => {});

        $('tippForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const r = await call('tipp', { tipp: $('tippText').value });
            if (!r.ok) $('hostStatus').textContent = fehlerText(r);
            refresh();
        });

        $('startBtn').addEventListener('click', async () => {
            const r = await call('start');
            $('hostStatus').textContent = r.ok ? '' : fehlerText(r);
            refresh();
        });
        $('weiterBtn').addEventListener('click', async () => {
            const r = await call('weiter');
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
