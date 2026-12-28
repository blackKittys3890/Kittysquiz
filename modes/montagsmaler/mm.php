<?php
// Version 1.9
// Montagsmaler: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/../host_settings_lib.php';
require_once __DIR__ . '/mm_lib.php';
require_once __DIR__ . '/../mode_redirect.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
mm_schema(); // Tabelle für KI-Zähler wird beim Öffnen automatisch angelegt
kr_lang(); // Sprache früh festlegen, damit das Cookie noch gesetzt werden kann

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'montagsmaler')")->execute([$code, $me]);
    header('Location: /modes/montagsmaler/mm.php?code=' . $code);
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
$sprache = kr_lang() === 'en' ? 'en' : 'de';

// Modus wechseln (nur Host). Muss vor der HTML-Ausgabe stehen, sonst scheitert die Weiterleitung.
if ($isHost && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = (string)$_POST['switch_mode'];
    if (array_key_exists($newMode, hs_mode_urls()) && mode_selectable($newMode)) {
        db()->prepare('UPDATE kr_rooms SET mode = ? WHERE id = ?')->execute([$newMode, $room['id']]);
        if ($newMode === 'schnellmodus') db()->prepare('UPDATE kr_rooms SET board_round = 1 WHERE id = ?')->execute([$room['id']]);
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
    <title><?= t('mm.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 1100px; margin: 0 auto; padding: 88px 16px 40px; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.05); border: 1px solid #3b2a6b; border-radius: 12px; padding: 14px 16px; margin: 12px 0; }
        .kopf { display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between; }
        .phase { font-size: 18px; font-weight: bold; }
        .countdown { font-size: 28px; font-weight: bold; color: #ff6b8a; }
        .wort { font-size: 26px; font-weight: 900; color: #f5a623; }
        .btn { padding: 10px 16px; border-radius: 8px; border: none; background: #3b2a6b; color: #fff; font-weight: bold; cursor: pointer; }
        .btn.gold { background: #f5a623; color: #1a0f2e; }
        .btn.rot { background: #d6336c; }
        .btn:disabled { opacity: 0.4; cursor: default; }
        .hinweis { color: #c9bde8; font-size: 14px; }
        .status { color: #ff9ab0; min-height: 18px; font-size: 14px; }
        .spiel { display: grid; grid-template-columns: 1fr 320px; gap: 14px; }
        @media (max-width: 800px) { .spiel { grid-template-columns: 1fr; } }
        canvas { width: 100%; aspect-ratio: 4 / 3; background: #fff; border-radius: 10px; touch-action: none; cursor: crosshair; display: block; }
        canvas.aus { cursor: default; }
        .werkzeug { display: flex; gap: 8px; align-items: center; margin-top: 8px; flex-wrap: wrap; }
        .werkzeug input[type=color] { width: 44px; height: 34px; border: none; background: none; }
        .chat { height: 260px; overflow-y: auto; background: rgba(0,0,0,0.25); border-radius: 8px; padding: 8px; font-size: 15px; }
        .chat .zeile { margin: 4px 0; }
        .chat .treffer { color: #7dff9b; font-weight: bold; }
        .chat .meld { opacity: .45; text-decoration: none; margin-left: 6px; }
        .chat .meld:hover { opacity: 1; }
        .eingabe { display: flex; gap: 8px; margin-top: 8px; }
        .eingabe input, .host input, .host select { flex: 1; padding: 10px; border-radius: 8px; border: none; font-size: 15px; background: #fff; color: #1a0f2e; }
        .teamliste { margin-top: 6px; }
        .team { display: flex; align-items: center; gap: 8px; padding: 6px 8px; border-radius: 8px; background: rgba(255,255,255,0.04); margin: 4px 0; }
        .team .punkte { margin-left: auto; font-weight: bold; }
        .team.hat { outline: 2px solid #7dff9b; }
        .spieler-zeile { display: flex; align-items: center; gap: 8px; margin: 4px 0; font-size: 14px; }
        .spieler-zeile select { max-width: 150px; }
        .punkt { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }
        .punkt.on { background: #7dff9b; } .punkt.off { background: #555; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?php if ($isHost && dev_mode_on()): ?>
    <div style="position:fixed;left:10px;bottom:10px;z-index:9999;display:flex;gap:6px;align-items:center;background:#111;color:#eee;border:2px solid #ffd23f;border-radius:10px;padding:8px 10px;font:13px system-ui,sans-serif">
        <b>Dev:</b>
        <button class="btn" id="botAddBtn" type="button"><?= t('mm.bots_add') ?></button>
        <button class="btn" id="botRemBtn" type="button"><?= t('mm.bots_remove') ?></button>
    </div>
    <script>
    document.addEventListener('click', async e => {
        if (e.target.id !== 'botAddBtn' && e.target.id !== 'botRemBtn') return;
        const r = await fetch('/modes/montagsmaler/mm_api.php?code=' + encodeURIComponent(<?= json_encode($code) ?>) + '&action=' + (e.target.id === 'botAddBtn' ? 'bots_add' : 'bots_remove'), { method: 'POST' });
        const j = await r.json();
        if (!j.ok) alert(j.error || 'Fehler');
    });
    </script>
    <?php endif; ?>
    <?= mode_redirect_script('montagsmaler') ?>

    <div class="wrap">
        <h1><?= t('mm.titel') ?> – <?= t('mm.raum') ?> <?= $codeEsc ?></h1>

        <div class="karte kopf">
            <div>
                <div class="phase" id="phaseText"><?= t('mm.laedt') ?></div>
                <div class="hinweis" id="malerText"></div>
                <div class="wort" id="wortText"></div>
            </div>
            <div class="countdown" id="countdown"></div>
            <div id="aktionen"></div>
        </div>

        <div class="spiel">
            <div>
                <div class="karte">
                    <canvas id="leinwand" width="800" height="600"></canvas>
                    <div class="werkzeug" id="werkzeug" style="display:none">
                        <input type="color" id="farbe" value="#1a0f2e" title="<?= htmlspecialchars(t('mm.farbe')) ?>">
                        <select id="breite" title="<?= htmlspecialchars(t('mm.breite')) ?>">
                            <option value="3"><?= t('mm.fein') ?></option>
                            <option value="8" selected><?= t('mm.mittel') ?></option>
                            <option value="18"><?= t('mm.dick') ?></option>
                        </select>
                    </div>
                </div>
            </div>

            <div>
                <div class="karte">
                    <div class="chat" id="chat"></div>
                    <div class="eingabe" id="ratenBox" style="display:none">
                        <input id="raten" maxlength="80" placeholder="<?= htmlspecialchars(t('mm.raten_platzhalter')) ?>" autocomplete="off">
                        <button class="btn gold" id="ratenBtn" type="button"><?= t('mm.senden') ?></button>
                    </div>
                    <div class="status" id="ratenStatus"></div>
                </div>

                <div class="karte">
                    <div><strong><?= t('mm.teams') ?></strong></div>
                    <div class="teamliste" id="teams"></div>
                    <?php if ($isHost): ?>
                    <div class="host" style="margin-top:8px">
                        <button class="btn" id="teamAddBtn" type="button"><?= t('mm.team_add') ?></button>
                        <div style="margin-top:10px"><strong><?= t('mm.spieler_zuordnen') ?></strong></div>
                        <div id="spielerListe"></div>
                        <div style="margin-top:12px"><strong><?= t('mm.wort_eigen') ?></strong></div>
                        <div class="eingabe">
                            <input id="wortNeu" maxlength="80" placeholder="<?= htmlspecialchars(t('mm.wort_platzhalter')) ?>">
                            <button class="btn" id="wortAddBtn" type="button"><?= t('mm.hinzufuegen') ?></button>
                        </div>
                        <div class="status" id="hostStatus"></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

<script>
(() => {
    const CODE = <?= json_encode($code) ?>;
    const ICH = <?= json_encode($me) ?>;
    const HOST = <?= $isHost ? 'true' : 'false' ?>;
    const SPRACHE = <?= json_encode($sprache) ?>;
    const TX = <?= json_encode(t_gruppe('mm.')) ?>;
    const API = '/modes/montagsmaler/mm_api.php?code=' + encodeURIComponent(CODE);
    const $ = id => document.getElementById(id);
    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    const canvas = $('leinwand');
    const ctx = canvas.getContext('2d');
    let S = null, runde = -1, seit = 0, chatSeit = 0, malen = false, zug = null;
    let kommt = false;

    function fehlerText(code) { return TX['fehler_' + code] || TX.fehler; }

    async function post(aktion, daten = {}) {
        const body = new URLSearchParams({ ...daten });
        const r = await fetch(API + '&action=' + aktion, { method: 'POST', body });
        const j = await r.json().catch(() => ({ ok: false, error: 'http' }));
        return j;
    }

    // Striche normiert (0..1), damit jeder Bildschirm sie gleich zeigt
    function zeichneZug(z) {
        if (!z || !Array.isArray(z.p) || z.p.length < 1) return;
        ctx.strokeStyle = z.c || '#1a0f2e';
        ctx.lineWidth = (z.w || 8) * canvas.width / 800;
        ctx.lineCap = 'round'; ctx.lineJoin = 'round';
        ctx.beginPath();
        z.p.forEach(([x, y], i) => {
            const px = x * canvas.width, py = y * canvas.height;
            i === 0 ? ctx.moveTo(px, py) : ctx.lineTo(px, py);
        });
        ctx.stroke();
    }

    function punkt(e) {
        const r = canvas.getBoundingClientRect();
        return [(e.clientX - r.left) / r.width, (e.clientY - r.top) / r.height];
    }

    canvas.addEventListener('pointerdown', e => {
        if (!malen) return;
        canvas.setPointerCapture(e.pointerId);
        zug = { c: $('farbe').value, w: +$('breite').value, p: [punkt(e)] };
    });
    canvas.addEventListener('pointermove', e => {
        if (!malen || !zug) return;
        zug.p.push(punkt(e));
        const n = zug.p.length;
        if (n >= 2) zeichneZug({ c: zug.c, w: zug.w, p: zug.p.slice(n - 2) });
    });
    async function ende() {
        if (!malen || !zug) return;
        const fertig = zug; zug = null;
        if (fertig.p.length >= 1) {
            await post('strich', { zug: JSON.stringify(fertig) });
        }
    }
    canvas.addEventListener('pointerup', ende);
    canvas.addEventListener('pointercancel', ende);

    function setzeRunde(neu) {
        if (neu === runde) return;
        runde = neu;
        seit = 0; chatSeit = 0;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        $('chat').innerHTML = '';
    }

    function zeigeChat(eintraege) {
        const box = $('chat');
        for (const c of eintraege) {
            const div = document.createElement('div');
            div.className = 'zeile' + (c.treffer ? ' treffer' : '');
            div.innerHTML = c.treffer
                ? '✔ ' + esc(c.name) + ' ' + esc(TX.hat_erraten)
                : '<strong>' + esc(c.name) + ':</strong> ' + esc(c.text)
                  + ' <a class="meld" href="/melden.php?typ=chat&amp;raum=' + encodeURIComponent(<?= json_encode($code) ?>) + '&amp;msg=' + parseInt(c.id, 10) + '" target="_blank" rel="noopener" title="Melden">⚑</a>';
            box.appendChild(div);
        }
        if (eintraege.length) box.scrollTop = box.scrollHeight;
    }

    let sigTeams = '', sigSpieler = '', sigAktion = '';

    function zeigeTeams(s) {
        const hatGetroffen = new Set(s.treffer);
        const sig = JSON.stringify([s.teams, s.treffer]);
        if (sig !== sigTeams) { sigTeams = sig; $('teams').innerHTML = s.teams.map(t => `
            <div class="team ${hatGetroffen.has(t.id) ? 'hat' : ''}">
                <span class="punkt on" style="background:${esc(t.color)}"></span>
                <span>${esc(t.name)}</span>
                <span class="punkte">${t.points}</span>
            </div>`).join('') || `<div class="hinweis">${esc(TX.keine_teams)}</div>`; }
        if (HOST) {
            const sigS = JSON.stringify([s.spieler, s.teams]);
            if (sigS === sigSpieler) return;
            sigSpieler = sigS;
            $('spielerListe').innerHTML = s.spieler.map(sp => `
                <div class="spieler-zeile">
                    <span class="punkt ${sp.online ? 'on' : 'off'}"></span>
                    <span>${esc(sp.name)}</span>
                    <select data-id="${esc(sp.id)}">
                        <option value="0">${esc(TX.kein_team)}</option>
                        ${s.teams.map(t => `<option value="${t.id}" ${sp.team === t.id ? 'selected' : ''}>${esc(t.name)}</option>`).join('')}
                    </select>
                </div>`).join('');
        }
    }

    function zeigeStatus(s) {
        const phaseTexte = { lobby: TX.phase_lobby, malen: TX.phase_malen, auswertung: TX.phase_auswertung };
        $('phaseText').textContent = phaseTexte[s.phase] || '';
        $('malerText').textContent = s.phase === 'malen' || s.phase === 'auswertung' ? (TX.maler + ': ' + (s.maler_name || '–')) : '';
        $('wortText').textContent = s.wort ? (s.phase === 'auswertung' ? TX.wort_war + ' ' + s.wort : TX.dein_wort + ' ' + s.wort) : '';
        $('countdown').textContent = s.phase === 'malen' ? s.ende_sek + ' s' : '';

        malen = s.phase === 'malen' && s.maler_id === ICH;
        canvas.classList.toggle('aus', !malen);
        $('werkzeug').style.display = malen ? '' : 'none';
        $('ratenBox').style.display = (s.phase === 'malen' && !malen && s.ich_team && s.ich_team === s.maler_team) ? '' : 'none';

        if (HOST) {
            const bereit = !s.teams_fehler;
            const sig = s.phase + '|' + (s.teams_fehler || '');
            if (sig !== sigAktion) {
                sigAktion = sig;
                $('aktionen').innerHTML = `
                    <button class="btn gold" id="startBtn" type="button" ${(s.phase === 'malen' || !bereit) ? 'disabled' : ''}>
                        ${s.phase === 'lobby' ? TX.starten : TX.naechste}
                    </button>
                    ${s.phase === 'malen' ? `<button class="btn rot" id="endeBtn" type="button">${esc(TX.beenden)}</button>` : ''}
                    <div class="status">${s.teams_fehler ? esc(fehlerText(s.teams_fehler)) : ''}</div>`;
            }
        }
    }

    function pruefe(j) {
        if (!j.ok) {
            const el = HOST ? $('hostStatus') : $('ratenStatus');
            if (el) el.textContent = fehlerText(j.error);
        }
        return j;
    }

    // Striche anderer Spieler auf die Leinwand bringen
    function nimmStriche(s) {
        for (const st of s.striche) {
            if (st.zug) zeichneZug(st.zug);
            seit = Math.max(seit, st.id);
        }
    }

    async function lade() {
        if (kommt) return; kommt = true;
        try {
            const r = await fetch(API + '&action=state&seit=' + seit + '&chat=' + chatSeit, { cache: 'no-store' });
            const s = await r.json();
            if (!s.ok) { kommt = false; return; }
            S = s;
            if (s.runde !== runde) { setzeRunde(s.runde); }
            nimmStriche(s);
            if (s.chat.length) { zeigeChat(s.chat); chatSeit = Math.max(chatSeit, ...s.chat.map(c => c.id)); }
            zeigeTeams(s);
            zeigeStatus(s);
        } catch (e) {}
        kommt = false;
    }

    $('ratenBtn') && ($('ratenBtn').onclick = async () => {
        const text = $('raten').value.trim();
        if (!text) return;
        const j = await post('raten', { text });
        if (j.ok) $('raten').value = '';
        $('ratenStatus').textContent = j.ok ? (j.treffer ? TX.richtig : '') : fehlerText(j.error);
    });
    $('raten') && $('raten').addEventListener('keydown', e => { if (e.key === 'Enter') $('ratenBtn').click(); });

    if (HOST) {
        document.addEventListener('click', async e => {
            if (e.target.id === 'startBtn') { pruefe(await post('start', { sprache: SPRACHE })); return; }
            if (e.target.id === 'endeBtn') { pruefe(await post('beenden')); return; }
            if (e.target.id === 'teamAddBtn') pruefe(await post('team_add'));
            if (e.target.id === 'wortAddBtn') {
                const w = $('wortNeu').value.trim();
                if (w) { const j = await post('wort_add', { wort: w }); if (j.ok) $('wortNeu').value = ''; pruefe(j); }
            }
        });
        document.addEventListener('change', async e => {
            if (e.target.matches('#spielerListe select')) {
                pruefe(await post('team_setzen', { discord_id: e.target.dataset.id, team_id: e.target.value }));
            }
        });
    }

    setInterval(lade, 1000);
    lade();
})();
</script>
</body>
</html>
