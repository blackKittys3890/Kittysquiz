<?php
// Version 1.6
// Stadt Land Fluss: Raum-Seite. Ohne Code wird ein neuer Raum angelegt.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/i18n.php';
require_once __DIR__ . '/slf_lib.php';
slf_schema(); // Tabellen werden beim Öffnen automatisch angelegt
kr_lang(); // Sprache früh festlegen, damit das Cookie noch gesetzt werden kann

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'stadt_land_fluss')")->execute([$code, $me]);
    header('Location: /modes/stadt_land_fluss/slf.php?code=' . $code);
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
$isHost = (string)$room['host_id'] === $me;
$codeEsc = htmlspecialchars($code, ENT_QUOTES);

// Modus wechseln (nur Host). Muss vor der HTML-Ausgabe stehen, sonst scheitert die Weiterleitung.
require_once dirname(__DIR__) . '/host_settings_lib.php';
require_once __DIR__ . '/../mode_redirect.php';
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
    <title><?= t('slf.titel') ?> <?= $codeEsc ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; color: #fff; background: #1a0f2e; }
        .wrap { max-width: 1000px; margin: 0 auto; padding: 88px 16px 40px; }
        h1 { margin: 0 0 6px; }
        .karte { background: rgba(255,255,255,0.05); border: 1px solid #3b2a6b; border-radius: 12px; padding: 14px 16px; margin: 12px 0; }
        .buchstabe { font-size: 72px; font-weight: 900; color: #f5a623; line-height: 1; }
        .kopf { display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between; }
        .phase { font-size: 18px; font-weight: bold; }
        .countdown { font-size: 28px; font-weight: bold; color: #ff6b8a; }
        .btn { padding: 10px 16px; border-radius: 8px; border: none; background: #3b2a6b; color: #fff; font-weight: bold; cursor: pointer; }
        .btn.gold { background: #f5a623; color: #1a0f2e; }
        .btn.rot { background: #d6336c; }
        .btn:disabled { opacity: 0.4; cursor: default; }
        .kat-feld { display: grid; grid-template-columns: 1fr; gap: 8px; }
        .kat-feld label { font-weight: bold; color: #f5a623; font-size: 14px; }
        .kat-feld input { padding: 10px; border-radius: 8px; border: none; font-size: 16px; }
        textarea.kats { width: 100%; min-height: 90px; padding: 10px; border-radius: 8px; border: none; font-size: 15px; box-sizing: border-box; }
        .antw { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 8px; background: rgba(255,255,255,0.04); margin: 6px 0; }
        .antw.eigene { outline: 2px solid #7b2ff7; }
        .antw.ungueltig { opacity: 0.5; text-decoration: line-through; }
        .antw .text { flex: 1; font-size: 16px; }
        .antw .name { font-size: 12px; color: #bcb3d6; }
        .votes { display: flex; gap: 6px; align-items: center; }
        .votes button { padding: 6px 10px; border-radius: 6px; border: none; background: #3b2a6b; color: #fff; cursor: pointer; font-weight: bold; }
        .votes button.aktiv { background: #8ef59a; color: #1a0f2e; }
        .votes button.aktivRot { background: #ff6b8a; color: #1a0f2e; }
        .votes button:disabled { opacity: 0.4; cursor: default; }
        .kat-titel { font-weight: bold; color: #f5a623; margin-top: 14px; }
        table.punkte { width: 100%; border-collapse: collapse; }
        table.punkte td { padding: 6px 4px; border-bottom: 1px solid #3b2a6b; }
        img.lobby-av { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; vertical-align: middle; margin-right: 8px; }
        .hinweis { color: #bcb3d6; font-size: 14px; }
        .status { font-size: 13px; color: #8ef59a; min-height: 16px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?= mode_redirect_script('stadt_land_fluss') ?>

    <div class="wrap">
        <h1><?= t('slf.titel') ?> – <?= t('slf.raum') ?> <?= $codeEsc ?></h1>

        <div class="karte kopf">
            <div>
                <div class="hinweis"><?= t('slf.buchstabe') ?></div>
                <div class="buchstabe" id="buchstabe">–</div>
            </div>
            <div>
                <div class="phase" id="phaseText"><?= t('slf.laedt') ?></div>
                <div class="countdown" id="countdown"></div>
                <div class="hinweis" id="rundeText"></div>
            </div>
            <div id="aktionen"></div>
        </div>

        <div class="karte" id="kategorienKarte" style="display:none">
            <div class="kat-titel"><?= t('slf.kat_liste') ?></div>
            <div id="kategorienListe" class="hinweis" style="font-size:16px; color:#fff"></div>
        </div>

        <?php if ($isHost): ?>
        <div class="karte" id="hostPanel">
            <div class="kat-titel"><?= t('slf.kat_titel') ?></div>
            <div class="hinweis"><?= t('slf.kat_hinweis') ?></div>
            <textarea class="kats" id="katInput" placeholder="Stadt&#10;Land&#10;Fluss&#10;Tier&#10;Name&#10;Essen"></textarea>
            <div style="margin-top:8px"><button class="btn gold" id="startBtn" type="button"><?= t('slf.starten') ?></button></div>
            <div class="status" id="hostStatus"></div>
        </div>
        <?php endif; ?>

        <div class="karte" id="vorschlagPanel">
            <div class="kat-titel"><?= t('slf.vorschlag_titel') ?></div>
            <div class="hinweis"><?= t('slf.vorschlag_hinweis') ?></div>
            <?php if (!$isHost): ?>
            <div class="eingabe" style="display:flex; gap:8px; margin-top:8px">
                <input id="vorschlagText" maxlength="60" placeholder="<?= htmlspecialchars(t('slf.vorschlag_platz')) ?>" style="flex:1">
                <button class="btn" id="vorschlagBtn" type="button"><?= t('slf.vorschlag_senden') ?></button>
            </div>
            <?php endif; ?>
            <div id="vorschlagListe" style="margin-top:8px"></div>
            <div class="status" id="vorschlagStatus"></div>
        </div>

        <div class="karte" id="schreibPanel" style="display:none">
            <div class="kat-titel"><?= t('slf.antworten') ?></div>
            <div id="felder"></div>
            <div style="margin-top:10px; display:flex; gap:10px; align-items:center">
                <button class="btn rot" id="stoppBtn" type="button"><?= t('slf.stopp') ?></button>
                <span class="hinweis"><?= t('slf.stopp_hinweis') ?></span>
            </div>
            <div class="status" id="saveStatus"></div>
        </div>

        <div class="karte" id="abstimmPanel" style="display:none">
            <div class="kat-titel"><?= t('slf.abstimmung') ?></div>
            <div class="hinweis"><?= t('slf.abstimmung_hinweis') ?></div>
            <div id="abstimmListe"></div>
        </div>

        <div class="karte" id="ergebnisPanel" style="display:none">
            <div class="kat-titel"><?= t('slf.ergebnis') ?></div>
            <div id="ergebnisListe"></div>
        </div>

        <div class="karte">
            <div class="kat-titel"><?= $isHost ? t('slf.lobby') : t('slf.punkte') ?></div>
            <table class="punkte" id="punkteTabelle"></table>
        </div>
    </div>

<script>
(function () {
    const CODE = <?= json_encode($code) ?>;
    const ME_HOST = <?= json_encode($isHost) ?>;
    const API = '/modes/stadt_land_fluss/slf_api.php?code=' + encodeURIComponent(CODE);
    const TX = <?= json_encode(t_gruppe('slf.')) ?>;

    let S = null;
    let lastRunde = -1;
    let stoppEndeLokal = 0;
    let saveTimer = null;
    let katTimer = null;
    let katGeaendert = false;
    const eingaben = {};

    const $ = (id) => document.getElementById(id);
    const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    async function call(action, data) {
        const fd = new FormData();
        fd.append('action', action);
        for (const k in (data || {})) fd.append(k, data[k]);
        const r = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
        try { return await r.json(); }
        catch (e) { console.error('SLF Antwort ist kein JSON', action, e); return { ok: false, error: 'netz' }; }
    }

    async function state() {
        const r = await fetch(API + '&action=state', { credentials: 'same-origin' });
        return r.json();
    }

    // Eingaben sammeln und speichern
    function sammeln() {
        const daten = {};
        document.querySelectorAll('[data-kat]').forEach((el) => { daten[el.dataset.kat] = el.value; });
        return daten;
    }
    async function speichern() {
        if (!S || !['schreiben', 'stopp'].includes(S.phase)) return true;
        const res = await call('antwort', { antworten: JSON.stringify(sammeln()) });
        $('saveStatus').textContent = res.ok ? TX.gespeichert : (TX.fehler + ': ' + (res.error || '?'));
        return res.ok;
    }
    function eingabeGeaendert() {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(speichern, 700);
    }

    function felderAufbauen() {
        const box = $('felder');
        box.innerHTML = '';
        S.kategorien.forEach((kat, i) => {
            const wrap = document.createElement('div');
            wrap.className = 'kat-feld';
            wrap.innerHTML = '<label>' + esc(kat) + '</label>';
            const inp = document.createElement('input');
            inp.type = 'text';
            inp.maxLength = 80;
            inp.dataset.kat = String(i);
            inp.value = S.meine[String(i)] || '';
            inp.placeholder = S.buchstabe ? (S.buchstabe + '…') : '';
            inp.addEventListener('input', eingabeGeaendert);
            inp.addEventListener('blur', speichern);
            wrap.appendChild(inp);
            box.appendChild(wrap);
        });
    }

    function render() {
        if (!S) return;
        $('buchstabe').textContent = S.buchstabe || '–';
        $('phaseText').textContent = TX['phase.' + S.phase] || S.phase;
        $('rundeText').textContent = S.runde ? TX.runde.replace('{nr}', S.runde) : '';

        if (S.phase === 'stopp') {
            $('countdown').textContent = S.restSek + ' ' + TX.s;
        } else {
            $('countdown').textContent = '';
        }

        // Kategorien für alle sichtbar, sobald sie gesetzt sind
        $('kategorienKarte').style.display = S.kategorien.length ? '' : 'none';
        $('kategorienListe').textContent = S.kategorien.join(' · ');

        // Host-Bereich
        if (ME_HOST) {
            const laeuft = !['lobby', 'auswertung'].includes(S.phase);
            $('startBtn').disabled = laeuft;
            $('katInput').disabled = laeuft;
            if (!katGeaendert && $('katInput').value === '' && S.kategorien.length) {
                $('katInput').value = S.kategorien.join('\n');
            }
            const aktion = $('aktionen');
            aktion.innerHTML = '';
            if (S.phase !== 'lobby') {
                const ab = document.createElement('button');
                ab.className = 'btn rot';
                ab.type = 'button';
                ab.textContent = TX.abbrechen;
                ab.addEventListener('click', async () => {
                    if (!confirm(TX.abbrechen_frage)) return;
                    const r = await call('abbrechen');
                    if (!r.ok) alert(r.error);
                    refresh();
                });
                aktion.appendChild(ab);
            }
            if (S.phase === 'abstimmung') {
                const b = document.createElement('button');
                b.className = 'btn gold';
                b.type = 'button';
                b.textContent = TX.auswerten;
                b.addEventListener('click', async () => {
                    const r = await call('auswerten');
                    if (!r.ok) alert(r.error);
                    refresh();
                });
                aktion.appendChild(b);
            }
        }

        // Schreibbereich
        // Der Host beantwortet keine Kategorien, er sieht nur Themen und die Lobby
        const schreiben = !ME_HOST && ['schreiben', 'stopp'].includes(S.phase) && S.kategorien.length > 0;
        $('schreibPanel').style.display = schreiben ? '' : 'none';
        $('stoppBtn').disabled = S.phase !== 'schreiben';
        if (schreiben && (S.runde !== lastRunde)) {
            lastRunde = S.runde;
            felderAufbauen();
        }

        // Abstimmung
        $('abstimmPanel').style.display = (!ME_HOST && S.phase === 'abstimmung') ? '' : 'none';
        if (!ME_HOST && S.phase === 'abstimmung') renderAbstimmung();

        // Ergebnis
        $('ergebnisPanel').style.display = (!ME_HOST && S.phase === 'auswertung') ? '' : 'none';
        if (!ME_HOST && S.phase === 'auswertung') renderErgebnis();

        renderPunkte();
    }

    function gruppiert() {
        const map = {};
        (S.antworten || []).forEach((a) => { (map[a.kat] = map[a.kat] || []).push(a); });
        return map;
    }

    function renderAbstimmung() {
        const box = $('abstimmListe');
        box.innerHTML = '';
        const gruppen = gruppiert();
        S.kategorien.forEach((kat, i) => {
            const liste = (gruppen[i] || []);
            if (!liste.length) return;
            const titel = document.createElement('div');
            titel.className = 'kat-titel';
            titel.textContent = kat;
            box.appendChild(titel);
            liste.forEach((a) => {
                const zeile = document.createElement('div');
                zeile.className = 'antw' + (a.eigene ? ' eigene' : '');
                const passt = S.buchstabe && a.antwort.toUpperCase().startsWith(S.buchstabe);
                zeile.innerHTML = '<div class="text">' + esc(a.antwort) +
                    (passt ? '' : ' <span class="hinweis">' + TX.passt_nicht + '</span>') +
                    '<div class="name">' + esc(a.name) + (a.eigene ? ' ' + TX.du : '') + ' · ▲ ' + a.up + ' ▼ ' + a.down + '</div></div>';
                if (!a.eigene) {
                    const v = document.createElement('div');
                    v.className = 'votes';
                    const up = document.createElement('button');
                    up.type = 'button';
                    up.textContent = '▲';
                    up.className = a.meineStimme === 1 ? 'aktiv' : '';
                    up.addEventListener('click', () => vote(a.id, a.meineStimme === 1 ? 0 : 1));
                    const down = document.createElement('button');
                    down.type = 'button';
                    down.textContent = '▼';
                    down.className = a.meineStimme === -1 ? 'aktivRot' : '';
                    down.addEventListener('click', () => vote(a.id, a.meineStimme === -1 ? 0 : -1));
                    v.appendChild(up);
                    v.appendChild(down);
                    zeile.appendChild(v);
                }
                box.appendChild(zeile);
            });
        });
        if (!box.innerHTML) box.innerHTML = '<div class="hinweis">' + TX.keine_antworten + '</div>';
    }

    async function vote(id, wert) {
        const r = await call('vote', { antwort_id: id, wert: wert });
        if (!r.ok) alert(r.error);
        refresh();
    }

    function renderErgebnis() {
        const box = $('ergebnisListe');
        box.innerHTML = '';
        const gruppen = gruppiert();
        S.kategorien.forEach((kat, i) => {
            const liste = (gruppen[i] || []);
            if (!liste.length) return;
            const titel = document.createElement('div');
            titel.className = 'kat-titel';
            titel.textContent = kat;
            box.appendChild(titel);
            liste.forEach((a) => {
                const zeile = document.createElement('div');
                zeile.className = 'antw' + (a.gueltig ? '' : ' ungueltig');
                zeile.innerHTML = '<div class="text">' + esc(a.antwort) + '<div class="name">' + esc(a.name) +
                    ' · ▲ ' + a.up + ' ▼ ' + a.down + '</div></div><div><b>' + (a.gueltig ? '+' + a.punkte : '0') + '</b></div>';
                box.appendChild(zeile);
            });
        });
        if (!box.innerHTML) box.innerHTML = '<div class="hinweis">' + TX.keine_antworten + '</div>';
    }

    function renderPunkte() {
        const t = $('punkteTabelle');
        t.innerHTML = '';
        (S.punkte || []).forEach((p) => {
            const tr = document.createElement('tr');
            const bild = p.avatar ? '<img class="lobby-av" src="' + esc(p.avatar) + '" alt="">' : '';
            tr.innerHTML = '<td>' + bild + esc(p.name) + (p.eigene ? ' ' + TX.du : '') + '</td><td style="text-align:right"><b>' + p.punkte + '</b></td>';
            t.appendChild(tr);
        });
    }

    async function refresh() {
        try {
            const d = await state();
            if (d.ok === false) return;
            S = d;
            // Vorschläge zuerst zeichnen, damit ein Fehler im übrigen Rendern sie nicht verdeckt
            renderVorschlaege();
            render();
        } catch (e) { /* Netzfehler: nächster Versuch */ }
    }

    // Themen-Vorschläge: Spieler schlagen vor, der Host übernimmt oder lehnt ab
    const VORSCHLAG_TX = {
        leer: <?= json_encode(t('slf.vorschlag_leer')) ?>,
        annehmen: <?= json_encode(t('slf.vorschlag_annehmen')) ?>,
        ablehnen: <?= json_encode(t('slf.vorschlag_ablehnen')) ?>,
        zu_viele: <?= json_encode(t('slf.vorschlag_zu_viele')) ?>
    };
    function renderVorschlaege() {
        const box = $('vorschlagListe');
        if (!box || !S) return;
        const liste = S.vorschlaege || [];
        box.innerHTML = '';
        if (liste.length === 0) {
            const leer = document.createElement('div');
            leer.className = 'hinweis';
            leer.textContent = VORSCHLAG_TX.leer;
            box.append(leer);
            return;
        }
        liste.forEach((v) => {
            const zeile = document.createElement('div');
            zeile.style.cssText = 'display:flex; gap:8px; align-items:center; margin:4px 0';
            const text = document.createElement('span');
            text.style.flex = '1';
            text.textContent = v.name + ': ' + v.text;
            zeile.append(text);
            if (ME_HOST) {
                const ja = document.createElement('button');
                ja.className = 'btn small'; ja.type = 'button'; ja.textContent = VORSCHLAG_TX.annehmen;
                ja.addEventListener('click', async () => {
                    const k = $('katInput');
                    if (k) {
                        k.value = (k.value.trim() ? k.value.trimEnd() + '\n' : '') + v.text;
                        katGeaendert = true;
                        await kategorienSpeichern();
                    }
                    await call('vorschlag_annehmen', { id: v.id });
                    refresh();
                });
                const nein = document.createElement('button');
                nein.className = 'btn small'; nein.type = 'button'; nein.textContent = VORSCHLAG_TX.ablehnen;
                nein.addEventListener('click', async () => {
                    await call('vorschlag_ablehnen', { id: v.id });
                    refresh();
                });
                zeile.append(ja, nein);
            }
            box.append(zeile);
        });
    }
    if ($('vorschlagBtn')) {
        $('vorschlagBtn').addEventListener('click', async () => {
            const text = $('vorschlagText').value.trim();
            if (!text) return;
            const r = await call('vorschlag', { text });
            if (r.ok) { $('vorschlagText').value = ''; refresh(); }
            else $('vorschlagStatus').textContent = r.error === 'zu_viele' ? VORSCHLAG_TX.zu_viele : (r.error || '');
        });
    }

    $('stoppBtn').addEventListener('click', async () => {
        await speichern();
        const r = await call('stopp');
        if (!r.ok) alert(r.error);
        refresh();
    });

    // Host: Kategorien speichern (für alle in der Lobby sichtbar)
    async function kategorienSpeichern() {
        const r = await call('kategorien_speichern', { kategorien: $('katInput').value });
        $('hostStatus').textContent = r.ok ? TX.gespeichert : (TX.fehler + ': ' + (r.error || '?'));
        return r.ok;
    }

    if (ME_HOST && $('startBtn')) {
        $('katInput').addEventListener('input', () => {
            katGeaendert = true;
            clearTimeout(katTimer);
            katTimer = setTimeout(kategorienSpeichern, 700);
        });
        $('katInput').addEventListener('blur', kategorienSpeichern);
        $('startBtn').addEventListener('click', async () => {
            clearTimeout(katTimer);
            const r = await call('start', { kategorien: $('katInput').value });
            $('hostStatus').textContent = r.ok ? TX.gestartet
                : (r.error === 'running' ? TX.laeuft : TX.fehler + ': ' + (r.error || '?'));
            refresh();
        });
    }

    refresh();
    setInterval(refresh, 1000);
})();
</script>
</body>
</html>
<!-- Version 1.0 -->
