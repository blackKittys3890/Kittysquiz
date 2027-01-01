<?php
// Version 1.1
// Codenames: Raum-Seite. Ohne Host, jeder wählt sein Team. Spielstand kommt von cn_api.php.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once dirname(__DIR__, 2) . '/prefs_lib.php';
require_once dirname(__DIR__, 2) . '/seo_lib.php';
require_once dirname(__DIR__) . '/host_settings_lib.php';
require_once dirname(__DIR__) . '/mode_redirect.php';
require_once __DIR__ . '/cn_lib.php';
cn_schema(); // Tabellen werden beim Öffnen automatisch angelegt
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'codenames')")->execute([$code, $me]);
    header('Location: /modes/codenames/codenames.php?code=' . $code);
    exit;
}

$st = db()->prepare('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) { ks_not_found('<p>Raum nicht gefunden.</p>'); }

db()->prepare('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()')
    ->execute([$room['id'], $me, $user['name'] ?? ($user['username'] ?? ''), $user['avatar'] ?? null]);
$codeEsc = htmlspecialchars($code, ENT_QUOTES);
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);

// Host-Schalter: Modus wechseln, Host-Menü (Spielmodus-Optionen)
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
<html lang="de">
<head>
    <link rel="icon" href="/icon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Codenames – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <link rel="stylesheet" href="/css/base.css?v=1">
    <style>
        .cn-wrap { max-width: 980px; margin: 0 auto; padding: 16px; }
        .cn-team { display: inline-block; padding: 8px 14px; border-radius: 12px; font-weight: 700; margin: 4px; cursor: pointer; border: 2px solid transparent; }
        .cn-team.rot { background: #c62828; color: #fff; }
        .cn-team.blau { background: #1565c0; color: #fff; }
        .cn-team.aktiv { border-color: #fff; }
        .cn-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-top: 12px; }
        .cn-karte { aspect-ratio: 16 / 10; border-radius: 10px; display: flex; align-items: center; justify-content: center; text-align: center; font-weight: 700; font-size: clamp(11px, 2.2vw, 17px); padding: 4px; background: #efe6d2; color: #1d1030; border: none; cursor: pointer; word-break: break-word; }
        .cn-karte:disabled { cursor: default; }
        .cn-karte.rot { background: #e53935; color: #fff; }
        .cn-karte.blau { background: #1e88e5; color: #fff; }
        .cn-karte.neutral { background: #d7c9a6; }
        .cn-karte.attentat { background: #111; color: #fff; }
        .cn-karte.offen-rot, .cn-karte.offen-blau, .cn-karte.offen-neutral, .cn-karte.offen-attentat { opacity: .85; }
        .cn-status { font-size: 1.1rem; font-weight: 700; margin: 10px 0; }
        .cn-hinweis-form input { padding: 8px; border-radius: 8px; border: 1px solid #888; margin-right: 6px; }
        .cn-muted { color: #cbbcf0; font-size: .95rem; }
        .farbenblind .cn-karte.rot { background: #e69f00; color: #111; }
        .farbenblind .cn-karte.blau { background: #0072b2; color: #fff; }
        .farbenblind .cn-team.rot { background: #e69f00; color: #111; }
        .farbenblind .cn-team.blau { background: #0072b2; color: #fff; }
    </style>
    <?= prefs_script_tag() ?>
</head>
<body>
<?php require dirname(__DIR__) . '/lobby_button.php'; ?>
<?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
<?php require dirname(__DIR__) . '/host_menu.php'; ?>
<?= mode_redirect_script('codenames') ?>
<div class="cn-wrap">
    <p>Raum <strong><?= $codeEsc ?></strong></p>
    <h1>Codenames</h1>
    <p class="cn-muted">Kein Host: Jeder wählt sein Team. Pro Team gibt ein Meister Hinweise, die anderen raten. Wer den Attentäter aufdeckt, verliert.</p>

    <div>
        <span class="cn-muted">Dein Team:</span>
        <span class="cn-team rot" data-team="rot">Rot</span>
        <span class="cn-team blau" data-team="blau">Blau</span>
    </div>

    <div class="cn-status" id="status">Lade …</div>

    <div id="startBereich" style="display:none">
        <button class="btn" id="startBtn" type="button">Spiel starten</button>
        <span class="cn-muted" id="startHinweis"></span>
    </div>

    <div id="hinweisBereich" style="display:none; margin-top:10px">
        <form class="cn-hinweis-form" id="hinweisForm">
            <input name="wort" id="hinweisWort" maxlength="40" placeholder="Ein Wort" required>
            <input name="zahl" id="hinweisZahl" type="number" min="0" max="9" value="1" required style="width:80px">
            <button class="btn" type="submit">Hinweis geben</button>
        </form>
    </div>

    <div id="zugBereich" style="display:none; margin-top:10px">
        <button class="btn grey" id="zugEndeBtn" type="button">Zug beenden</button>
    </div>

    <div class="cn-grid" id="grid"></div>

    <h3 style="margin-top:18px">Mitspielende</h3>
    <div id="spielerListe" class="cn-muted"></div>
</div>

<script>
const CODE = <?= json_encode($code) ?>;
const API = '/modes/codenames/cn_api.php?code=' + encodeURIComponent(CODE);
let S = null;
const TEAM_NAME = { rot: 'Rot', blau: 'Blau' };

async function call(aktion, daten = {}) {
    const body = new URLSearchParams({ code: CODE, ...daten });
    const r = await fetch(API + '&action=' + aktion, { method: 'POST', body, credentials: 'same-origin' });
    const j = await r.json().catch(() => ({ ok: false }));
    if (!j.ok) { alert(fehlerText(j.error)); }
    await refresh();
    return j;
}

function fehlerText(e) {
    return ({
        zu_wenige: 'Jedes Team braucht mindestens 2 Mitspielende.',
        running: 'Das Spiel läuft schon.',
        hinweis: 'Der Hinweis passt nicht: ein Wort ohne Leerzeichen, nicht auf dem Feld, Zahl von 0 bis 9.',
        nur_meister: 'Nur der Meister des Zugteams gibt den Hinweis.',
        nur_team_am_zug: 'Nur das Team am Zug darf raten.',
        falsche_phase: 'Gerade ist dafür nicht der richtige Moment.',
        schon_offen: 'Diese Karte ist schon offen.',
        team: 'Bitte wähle Rot oder Blau.'
    })[e] || 'Da ist etwas schiefgelaufen.';
}

async function refresh() {
    try {
        const r = await fetch(API + '&action=state', { credentials: 'same-origin' });
        const j = await r.json();
        if (j.ok) { S = j; render(); }
    } catch (e) {}
}

function render() {
    if (!S) return;
    document.querySelectorAll('.cn-team').forEach(b => b.classList.toggle('aktiv', b.dataset.team === S.mein_team));

    const teamText = S.phase === 'ende'
        ? `Spiel vorbei: ${TEAM_NAME[S.gewinner] || ''} hat gewonnen!`
        : S.phase === 'spiel'
            ? (S.am_zug === 'rot' ? 'Rot' : 'Blau') + ' ist am Zug' + (S.zug_phase === 'hinweis' ? ' – der Meister gibt den Hinweis.' : (S.hinweis ? ` – Hinweis: „${S.hinweis.wort}“ (${S.hinweis.zahl}).` : ''))
            : 'Wähle dein Team und warte, bis beide Teams besetzt sind.';
    document.getElementById('status').textContent = teamText;

    const meisterBereich = S.phase === 'spiel' && S.zug_phase === 'hinweis' && S.bin_meister && S.mein_team === S.am_zug;
    document.getElementById('hinweisBereich').style.display = meisterBereich ? '' : 'none';
    const darfBeenden = S.phase === 'spiel' && S.zug_phase === 'raten' && S.mein_team === S.am_zug && !S.bin_meister;
    document.getElementById('zugBereich').style.display = darfBeenden ? '' : 'none';
    const startOk = (S.phase === 'teams' || S.phase === 'ende');
    document.getElementById('startBereich').style.display = startOk ? '' : 'none';
    document.getElementById('startBtn').textContent = S.phase === 'ende' ? 'Neues Spiel starten' : 'Spiel starten';
    const rot = S.spieler.filter(p => p.team === 'rot').length;
    const blau = S.spieler.filter(p => p.team === 'blau').length;
    document.getElementById('startHinweis').textContent = `Rot: ${rot}, Blau: ${blau} (mindestens je 2 nötig)`;

    const grid = document.getElementById('grid');
    grid.innerHTML = '';
    S.karten.forEach(k => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'cn-karte' + (k.farbe ? ' ' + (k.aufgedeckt ? 'offen-' : '') + k.farbe : '');
        b.textContent = k.wort;
        const darfAufdecken = S.phase === 'spiel' && S.zug_phase === 'raten' && !S.bin_meister && S.mein_team === S.am_zug && !k.aufgedeckt;
        b.disabled = !darfAufdecken;
        b.addEventListener('click', () => call('aufdecken', { pos: k.pos }));
        grid.appendChild(b);
    });

    document.getElementById('spielerListe').textContent = S.spieler.map(p =>
        `${p.name}${p.eigene ? ' (du)' : ''}: ${p.team === 'keins' ? 'ohne Team' : TEAM_NAME[p.team]}${p.meister ? ' · Meister' : ''}`
    ).join(' · ');
}

document.querySelectorAll('.cn-team').forEach(b => b.addEventListener('click', () => call('team', { team: b.dataset.team })));
document.getElementById('startBtn').addEventListener('click', () => call('start'));
document.getElementById('hinweisForm').addEventListener('submit', (e) => {
    e.preventDefault();
    call('hinweis', { wort: document.getElementById('hinweisWort').value, zahl: document.getElementById('hinweisZahl').value })
        .then(() => { document.getElementById('hinweisWort').value = ''; });
});
document.getElementById('zugEndeBtn').addEventListener('click', () => call('zug_beenden'));

refresh();
setInterval(refresh, 1500);
</script>
</body>
</html>
