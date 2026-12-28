<?php
// Version 1.6
// Werwolf: Spielseite. Rollen, Nacht- und Tagphasen, Abstimmung. Die Spielstand-Daten kommen aus ww_state.php.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

// Zielseite je Spielmodus
function ww_mode_seite(string $mode, string $code): string
{
    $seiten = [
        'points'      => '/modes/board/board.php',
        'hearts'      => '/modes/herzen/herzen.php',
        'last_man_standing' => '/modes/last_man_standing/lms.php',
        'eingestuhlt' => '/modes/eingestuhlt/eingestuhlt.php',
        'dumm_drauf'  => '/modes/dumm_drauf/dumm_drauf.php',
        'werwolf'     => '/modes/werwolf/werwolf.php',
    ];
    return ($seiten[$mode] ?? '/modes/board/board.php') . '?code=' . urlencode($code);
}

$code = strtoupper($_GET['code'] ?? $_POST['code'] ?? '');
$st = db()->prepare('SELECT id, code, host_id, mode FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) { require_once __DIR__ . '/../../seo_lib.php'; ks_not_found('Raum nicht gefunden. <a href="/lobby.php">Zurück</a>'); }
$isHost = kr_room_is_host((int)$room['id'], (string)$user['id'], (string)$room['host_id']);
$roomId = (int)$room['id'];
$currentMode = $room['mode'] ?? 'points';

// Modus wechseln (nur Host). Muss vor der Weiterleitung stehen.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = $_POST['switch_mode'];
    if ($isHost && in_array($newMode, ['points', 'hearts', 'last_man_standing', 'eingestuhlt', 'dumm_drauf', 'werwolf'], true) && mode_selectable($newMode)) {
        db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?')->execute([$newMode, $code]);
        header('Location: ' . ww_mode_seite($newMode, $code));
        exit;
    }
}

if ($currentMode !== 'werwolf') {
    header('Location: ' . ww_mode_seite($currentMode, $code));
    exit;
}

db()->prepare('
    INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()
')->execute([$roomId, $user['id'], $user['name'] ?? $user['username'], $user['avatar']]);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Werwolf – <?= htmlspecialchars($code) ?></title>
    <link rel="stylesheet" href="/css/kr-tiles.css?v=4">
    <style>
        body { font-family: system-ui, sans-serif; background: #1f1438; color: #f5f0ff; margin: 0; padding: 20px; }
        h1 { margin: 10px 0; }
        .panel { background: rgba(255,255,255,.06); border-radius: 14px; padding: 18px; margin-bottom: 18px; }
        .panel h3 { margin: 4px 0 10px; }
        .phase { font-size: 20px; font-weight: bold; margin-bottom: 10px; }
        .rollen { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 10px; }
        .btn { padding: 10px 16px; margin: 4px; border-radius: 8px; border: none; background: #7b2ff7; color: #fff; font-weight: bold; cursor: pointer; }
        .btn:hover { filter: brightness(1.1); }
        .btn.grey { background: #444; }
        .btn.gewaehlt { background: #2bb673; }
        .muted { opacity: .75; font-size: 14px; }
        .aktion-liste { display: flex; flex-wrap: wrap; gap: 4px; margin: 6px 0; }
        .hostzeile { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 8px 0; }
        select { padding: 8px; border-radius: 8px; border: none; background: #3b2a6b; color: #fff; font-weight: bold; }
        label { font-size: 15px; }
    </style>
</head>
<body>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>

    <h1 style="margin-top: 88px;">Werwolf – Raum <?= htmlspecialchars($code) ?></h1>

    <div class="panel">
        <div class="phase" id="phase">Lade …</div>
        <div class="rollen">
            <span id="rolle"></span>
            <button class="btn grey" id="rolleBtn" type="button">Rolle zeigen</button>
        </div>
        <div id="aktion"></div>
    </div>

    <div class="panel" id="voicePanel" style="display:none"></div>
    <div class="panel" id="hostPanel" style="display:none"></div>

    <div class="kr-bar" id="krBar"></div>
    <div class="kr-tiles" id="players"></div>

    <script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.js"></script>
    <script src="/js/kr-cams.js?v=3"></script>
    <script src="/js/kr-tiles.js?v=1"></script>
    <script>
        const code = <?= json_encode($code) ?>;
        const myId = <?= json_encode((string)$user['id']) ?>;
        let S = null;
        let zeigeRolle = false;
        let lastAktionSig = '';
        let lastHostSig = '';

        function el(tag, cls, text) {
            const e = document.createElement(tag);
            if (cls) e.className = cls;
            if (text !== undefined) e.textContent = text;
            return e;
        }

        function knopf(label, onclick, cls) {
            const b = el('button', 'btn ' + (cls || ''), label);
            b.type = 'button';
            b.onclick = onclick;
            return b;
        }

        function auswahl(optionen, vorwahl) {
            const s = el('select');
            for (const o of optionen) {
                const opt = el('option', '', o.label);
                opt.value = o.value;
                s.append(opt);
            }
            if (vorwahl !== undefined) s.value = vorwahl;
            return s;
        }

        // Aktion an den Server schicken; danach den Stand neu laden
        async function api(action, extra) {
            const body = new URLSearchParams(Object.assign({ code, action }, extra || {}));
            try {
                const res = await fetch('/modes/werwolf/ww_api.php', { method: 'POST', body, cache: 'no-store' });
                const j = await res.json();
                if (!j.ok) alert(j.fehler || 'Das hat nicht geklappt.');
            } catch (e) {
                alert('Verbindung unterbrochen.');
            }
            load();
        }

        async function load() {
            try {
                const res = await fetch('/modes/werwolf/ww_state.php?code=' + encodeURIComponent(code), { cache: 'no-store' });
                if (res.ok) {
                    S = await res.json();
                    draw();
                }
            } catch (e) {}
            setTimeout(load, 2000);
        }

        function draw() {
            if (!S) return;
            drawPhase();
            drawRolle();
            drawAktion();
            drawHost();
            drawVoice();
            KRTiles.setPlayers(S.players.map(p => Object.assign({}, p, { out: !p.lebt, current: false })));
        }

        function drawPhase() {
            let txt;
            if (S.phase === 'idle') {
                txt = 'Warten auf den Start durch den Host.';
            } else if (S.phase === 'nacht') {
                txt = 'Nacht ' + S.tag + ': Das Dorf schläft.';
            } else if (S.phase === 'tag') {
                txt = 'Tag ' + S.tag + ': ' + (S.letzteTote.length
                    ? 'In der Nacht gestorben: ' + S.letzteTote.join(', ') + '.'
                    : 'Diese Nacht ist niemand gestorben.');
            } else {
                txt = 'Spiel vorbei. ' + (S.sieger === 'dorf' ? 'Das Dorf hat gewonnen!' : 'Die Werwölfe haben gewonnen!');
            }
            if (S.phase === 'nacht' && S.ausschluss) txt += ' Zuletzt ausgeschieden: ' + S.ausschluss + '.';
            document.getElementById('phase').textContent = txt;
        }

        function drawRolle() {
            const r = document.getElementById('rolle');
            const b = document.getElementById('rolleBtn');
            if (!S.me) {
                r.textContent = 'Du bist in dieser Runde nicht dabei.';
                b.style.display = 'none';
                return;
            }
            b.style.display = '';
            r.textContent = 'Deine Rolle: ' + (zeigeRolle ? S.me.rolleName : '••••••');
            b.textContent = zeigeRolle ? 'Verbergen' : 'Rolle zeigen';
        }

        document.getElementById('rolleBtn').onclick = () => { zeigeRolle = !zeigeRolle; if (S) drawRolle(); };

        // Der Aktionsbereich wird nur neu gebaut, wenn sich etwas geändert hat (Klicks gehen sonst verloren)
        function drawAktion() {
            const sig = JSON.stringify([S.phase, S.tag, S.nachtModus, S.me, S.isHost, S.players.map(p => [p.id, p.lebt, p.rolle, p.hatGehandelt])]);
            if (sig === lastAktionSig) return;
            lastAktionSig = sig;

            const box = document.getElementById('aktion');
            box.innerHTML = '';
            const hinweis = t => box.append(el('p', 'muted', t));

            if (!S.me) return;
            if (S.phase === 'idle') { hinweis('Der Host startet die Runde.'); return; }
            if (S.phase === 'vorbei') { hinweis('Der Host kann eine neue Runde starten.'); return; }
            if (!S.me.lebt) { hinweis('Du bist ausgeschieden und schaust zu.'); return; }

            const lebende = S.players.filter(p => p.lebt && !p.isMe);

            if (S.phase === 'nacht') {
                if (S.nachtModus === 'host') {
                    hinweis(S.isHost ? 'Die Nacht führst du im Host-Bereich unten.' : 'Der Host führt die Nacht. Schlaf gut!');
                    return;
                }
                const rolle = S.me.rolle;
                if (rolle === 'werwolf') {
                    box.append(el('h3', '', 'Wen fressen die Werwölfe?'));
                    if (S.me.wolfKameraden.length) hinweis('Deine Werwolf-Freunde: ' + S.me.wolfKameraden.join(', '));
                    const ziele = S.players.filter(p => p.lebt && p.rolle !== 'werwolf');
                    const reihe = el('div', 'aktion-liste');
                    for (const p of ziele) reihe.append(knopf(p.name, () => api('aktion', { aktion: 'wolf', ziel: p.id })));
                    box.append(reihe);
                } else if (rolle === 'seherin') {
                    box.append(el('h3', '', 'Wessen Rolle willst du sehen?'));
                    const reihe = el('div', 'aktion-liste');
                    for (const p of lebende) reihe.append(knopf(p.name, () => api('aktion', { aktion: 'seherin', ziel: p.id })));
                    box.append(reihe);
                    if (S.me.seherinErgebnis) {
                        const e = S.me.seherinErgebnis;
                        hinweis('Letztes Ergebnis: ' + e.name + ' ist ' + (e.istWerwolf ? 'ein Werwolf.' : 'kein Werwolf.'));
                    }
                } else if (rolle === 'hexe') {
                    box.append(el('h3', '', 'Hexe'));
                    hinweis('Opfer der Werwölfe: ' + (S.me.opferLive || 'noch unklar'));
                    const reihe = el('div', 'aktion-liste');
                    if (S.me.hexeHeil && S.me.opferLiveId) {
                        reihe.append(knopf('Heiltrank auf ' + S.me.opferLive, () => api('aktion', { aktion: 'hexe_heil', ziel: S.me.opferLiveId })));
                    }
                    if (S.me.hexeGift) {
                        for (const p of lebende) reihe.append(knopf('Gift auf ' + p.name, () => api('aktion', { aktion: 'hexe_gift', ziel: p.id }), 'grey'));
                    }
                    reihe.append(knopf('Nichts tun', () => api('aktion', { aktion: 'hexe_pass' }), 'grey'));
                    box.append(reihe);
                } else {
                    hinweis('Du schläfst. Warte, bis der Tag beginnt.');
                }
                if (S.me.aktionen.length) hinweis('Gespeichert. Du kannst deine Wahl bis zur Auswertung ändern.');
            }

            if (S.phase === 'tag') {
                const lebendeAlle = S.players.filter(p => p.lebt).length;
                box.append(el('h3', '', 'Wer soll ausscheiden?'));
                hinweis('Abgestimmt: ' + S.stimmenAbgegeben + ' von ' + lebendeAlle);
                const reihe = el('div', 'aktion-liste');
                for (const p of lebende) {
                    const b = knopf(p.name, () => api('stimme', { ziel: p.id }), S.me.stimme === p.id ? 'gewaehlt' : '');
                    reihe.append(b);
                }
                box.append(reihe);
            }
        }

        // Host-Bereich: Runde starten, Nacht und Abstimmung steuern
        function drawHost() {
            const hp = document.getElementById('hostPanel');
            if (!S.isHost) { hp.style.display = 'none'; return; }
            hp.style.display = '';
            const sig = JSON.stringify([S.phase, S.tag, S.nachtModus, S.fortschritt, S.stimmenAbgegeben, S.players.map(p => [p.id, p.lebt, p.rolle])]);
            if (sig === lastHostSig) return;
            lastHostSig = sig;
            hp.innerHTML = '';

            if (S.phase === 'idle' || S.phase === 'vorbei') {
                hp.append(el('h3', '', S.phase === 'vorbei' ? 'Neue Runde' : 'Runde starten'));
                const cbSeherin = el('input'); cbSeherin.type = 'checkbox'; cbSeherin.checked = true;
                const cbHexe = el('input'); cbHexe.type = 'checkbox'; cbHexe.checked = true;
                const cbMatratze = el('input'); cbMatratze.type = 'checkbox';
                const cbZuschauer = el('input'); cbZuschauer.type = 'checkbox'; cbZuschauer.checked = true;
                const nacht = auswahl([
                    { value: 'app', label: 'Jeder handelt selbst (in der App)' },
                    { value: 'host', label: 'Host führt die Nacht' },
                ]);
                const zeile = el('div', 'hostzeile');
                for (const [cb, text] of [[cbSeherin, 'Seherin'], [cbHexe, 'Hexe'], [cbMatratze, 'Dorfmatratze'], [cbZuschauer, 'Ausgeschiedene sehen Rollen']]) {
                    const l = el('label');
                    l.append(cb, ' ' + text);
                    zeile.append(l);
                }
                hp.append(zeile);
                const zeile2 = el('div', 'hostzeile');
                zeile2.append(el('span', '', 'Nacht:'), nacht);
                hp.append(zeile2);
                hp.append(knopf('Spiel starten', () => api('start', {
                    seherin: cbSeherin.checked ? 1 : 0,
                    hexe: cbHexe.checked ? 1 : 0,
                    matratze: cbMatratze.checked ? 1 : 0,
                    zuschauer: cbZuschauer.checked ? 1 : 0,
                    nacht: nacht.value,
                })));
                hp.append(el('p', 'muted', 'Mindestens 3 Spieler müssen im Raum sein. Werwölfe: etwa ein Viertel der Spieler.'));
            }

            if (S.phase === 'nacht') {
                hp.append(el('h3', '', 'Nacht ' + S.tag));
                hp.append(el('p', 'muted', 'Aktionen: ' + S.fortschritt.erledigt + ' von ' + S.fortschritt.gesamt + ' erledigt. Die Nacht wird automatisch ausgewertet, sobald alle dran waren.'));
                const modus = auswahl([
                    { value: 'app', label: 'Jeder handelt selbst (in der App)' },
                    { value: 'host', label: 'Host führt die Nacht' },
                ], S.nachtModus);
                modus.onchange = () => api('nacht_modus', { nacht: modus.value });
                const zeile = el('div', 'hostzeile');
                zeile.append(el('span', '', 'Modus:'), modus, knopf('Nacht auswerten', () => api('nacht_auswerten'), 'grey'));
                hp.append(zeile);

                if (S.nachtModus === 'host') {
                    hp.append(el('h3', '', 'Nachtaktionen eintragen'));
                    const lebende = S.players.filter(p => p.lebt);
                    const alle = lebende.map(p => ({ value: p.id, label: p.name }));
                    for (const p of lebende) {
                        if (!['werwolf', 'seherin', 'hexe'].includes(p.rolle)) continue;
                        const z = el('div', 'hostzeile');
                        z.append(el('span', '', p.name + ' (' + p.rolleName + '):'));
                        if (p.rolle === 'werwolf') {
                            const ziel = auswahl(lebende.filter(q => q.rolle !== 'werwolf').map(q => ({ value: q.id, label: q.name })));
                            z.append(ziel, knopf('Wolf-Wahl eintragen', () => api('aktion', { aktion: 'wolf', ziel: ziel.value, als: p.id })));
                        } else if (p.rolle === 'seherin') {
                            const ziel = auswahl(lebende.filter(q => q.id !== p.id).map(q => ({ value: q.id, label: q.name })));
                            z.append(ziel, knopf('Sehen eintragen', () => api('aktion', { aktion: 'seherin', ziel: ziel.value, als: p.id })));
                        } else {
                            const art = auswahl([
                                { value: 'hexe_heil', label: 'Heiltrank' },
                                { value: 'hexe_gift', label: 'Gifttrank' },
                                { value: 'hexe_pass', label: 'Nichts' },
                            ]);
                            const ziel = auswahl(alle.filter(q => q.value !== p.id));
                            z.append(art, ziel, knopf('Hexen-Wahl eintragen', () => api('aktion', {
                                aktion: art.value, ziel: ziel.value, als: p.id,
                            })));
                        }
                        hp.append(z);
                    }
                }
            }

            if (S.phase === 'tag') {
                hp.append(el('h3', '', 'Tag ' + S.tag));
                hp.append(el('p', 'muted', 'Stimmen: ' + S.stimmenAbgegeben + '. Wenn alle abgestimmt haben, zählt auf.'));
                hp.append(knopf('Abstimmung auszählen', () => api('auszaehlen')));
            }

            if (S.phase === 'vorbei') {
                hp.append(knopf('Spiel beenden', () => api('ende'), 'grey'));
            }
        }


        // ---- Ansagen (nur im Browser des Hosts) ----
        let stimmeAn = localStorage.getItem('ww_stimme') === '1';
        let sprache = localStorage.getItem('ww_sprache') === 'en' ? 'en' : 'de';
        let lastAnsageId = null;
        let ansageKette = Promise.resolve();

        function baueVoicePanel() {
            const vp = document.getElementById('voicePanel');
            vp.innerHTML = '';
            const cb = el('input');
            cb.type = 'checkbox';
            cb.checked = stimmeAn;
            cb.onchange = () => {
                stimmeAn = cb.checked;
                localStorage.setItem('ww_stimme', stimmeAn ? '1' : '0');
            };
            const sel = auswahl([{ value: 'de', label: 'Deutsch' }, { value: 'en', label: 'English' }], sprache);
            sel.onchange = () => {
                sprache = sel.value;
                localStorage.setItem('ww_sprache', sprache);
            };
            const l = el('label');
            l.append(cb, ' Ansagen abspielen');
            const zeile = el('div', 'hostzeile');
            zeile.append(l, el('span', '', 'Sprache:'), sel);
            vp.append(zeile, el('p', 'muted', 'Die Ansagen hören alle im Raum. Namen werden nicht angesagt.'));
        }

        // Eine Datei nach der anderen. Fehlt eine Datei, geht es mit der nächsten weiter.
        function ansagenSpielen(dateien) {
            for (const d of dateien) {
                ansageKette = ansageKette.then(() => spieleDatei(d));
            }
        }

        // Eine Datei abspielen und gleichzeitig in den LiveKit-Raum senden, damit alle sie hören
        async function spieleDatei(name) {
            const audio = new Audio('/modes/werwolf/voice/' + sprache + '/' + name + '.mp3');
            try {
                await audio.play(); // Fehlt die Datei oder blockt der Browser, geht es mit der nächsten weiter
            } catch (e) {
                return;
            }
            const LK = window.LivekitClient;
            const room = (typeof KRCams !== 'undefined' && KRCams.getRoom) ? KRCams.getRoom() : null;
            let pub = null;
            if (room && LK) {
                try {
                    const stream = audio.captureStream ? audio.captureStream() : audio.mozCaptureStream();
                    const track = stream.getAudioTracks()[0];
                    if (track) pub = await room.localParticipant.publishTrack(new LK.LocalAudioTrack(track), { name: 'ww-ansage' });
                } catch (e) { pub = null; }
            }
            await new Promise(resolve => {
                audio.onended = resolve;
                audio.onerror = resolve;
            });
            if (pub) {
                try { await room.localParticipant.unpublishTrack(pub.track || pub); } catch (e) {}
            }
        }

        function drawVoice() {
            const vp = document.getElementById('voicePanel');
            vp.style.display = S.isHost ? '' : 'none';
            if (!S.ansagen) return;
            // Der erste Stand nach dem Laden wird nicht abgespielt (sonst kommt die alte Ansage nochmal)
            if (lastAnsageId === null) { lastAnsageId = S.ansagen.id; return; }
            if (S.ansagen.id === lastAnsageId) return;
            lastAnsageId = S.ansagen.id;
            if (!S.isHost || !stimmeAn) return;
            ansagenSpielen(S.ansagen.dateien);
        }

        baueVoicePanel();

        KRTiles.mount({
            code: code,
            myId: myId,
            grid: 'players',
            bar: 'krBar',
            extra: p => {
                // Die eigene Rolle steht nur hinter „Rolle zeigen“, nicht unter der eigenen Kamera
                const text = [p.isMe ? null : p.rolleName, p.hatGehandelt === true ? '✔ gewählt' : ''].filter(Boolean).join(' · ');
                return text ? el('div', 'kr-status', text) : null;
            }
        });

        load();
    </script>
    <script>
    // Alle Spieler im Raum folgen dem Moduswechsel des Hosts
    (function () {
        const CUR = 'werwolf';
        const PAGES = { points: '/modes/board/board.php', hearts: '/modes/herzen/herzen.php', last_man_standing: '/modes/last_man_standing/lms.php', dumm_drauf: '/modes/dumm_drauf/dumm_drauf.php', eingestuhlt: '/modes/eingestuhlt/eingestuhlt.php', werwolf: '/modes/werwolf/werwolf.php', stadt_land_fluss: '/modes/stadt_land_fluss/slf.php', montagsmaler: '/modes/montagsmaler/mm.php', wuerde_eher: '/modes/wuerde_eher/wuerde_eher.php', zwei_wahrheiten: '/modes/zwei_wahrheiten/zwl.php', aktivitaet: '/modes/aktivitaet/raum.php', higher_lower: '/modes/higher_lower/raum.php' };
        const code = new URLSearchParams(location.search).get('code') || '';
        const hostDisplay = new URLSearchParams(location.search).get('host_display') === '1';
        const hostControlFrame = new URLSearchParams(location.search).get('host_control_frame') === '1';
        async function checkMode() {
            try {
                const res = await fetch('/api/room_mode.php?code=' + encodeURIComponent(code), { cache: 'no-store' });
                if (res.ok) {
                    const j = await res.json();
                    if (j.mode && j.mode !== CUR && PAGES[j.mode]) {
                        location.href = PAGES[j.mode] + '?code=' + encodeURIComponent(code) + (hostDisplay ? '&host_display=1' : '') + (hostControlFrame ? '&host_control_frame=1' : '');
                        return;
                    }
                }
            } catch (e) {}
            setTimeout(checkMode, 2000);
        }
        checkMode();
    })();
    </script>
    <script>(function(){try{var c=new URLSearchParams(location.search).get('code');if(c)localStorage.setItem('kr_last_room',JSON.stringify({code:c.toUpperCase(),t:Date.now()}));}catch(e){}})();</script>
    <script src="/js/bigtext.js"></script>
    <?php require_once dirname(__DIR__, 2) . '/dev_panel_lib.php'; echo dev_panel(strtoupper($_GET['code'] ?? ''), $_SERVER['REQUEST_URI'] ?? '/'); ?>
<?php require_once dirname(__DIR__) . '/mode_redirect.php'; echo mode_redirect_script('werwolf'); ?>
</body>
</html>
<!-- Version 1.2 -->