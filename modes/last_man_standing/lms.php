<?php
// Last Man Standing: Teams nennen Begriffe zu einer Oberkategorie, falsche Antwort kostet ein Herz.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__) . '/host_settings_lib.php';
require_once dirname(__DIR__) . '/mode_redirect.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$code = strtoupper(trim((string)($_GET['code'] ?? $_POST['code'] ?? '')));
$roomStmt = db()->prepare('SELECT id, code, host_id, mode FROM kr_rooms WHERE code = ?');
$roomStmt->execute([$code]);
$room = $roomStmt->fetch();
if (!$room) { http_response_code(404); echo 'Raum nicht gefunden.'; exit; }
$roomId = (int)$room['id'];
$me = (string)$user['id'];
$isHost = kr_room_is_host($roomId, $me, (string)$room['host_id']);
$currentMode = (string)($room['mode'] ?? 'points');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = (string)$_POST['switch_mode'];
    if ($isHost && array_key_exists($newMode, hs_mode_urls()) && mode_selectable($newMode)) {
        db()->prepare('UPDATE kr_rooms SET mode = ? WHERE id = ?')->execute([$newMode, $roomId]);
        header('Location: ' . hs_mode_url($newMode, $code));
        exit;
    }
}
if ($currentMode !== 'last_man_standing') {
    header('Location: ' . hs_mode_url($currentMode, $code));
    exit;
}

db()->prepare('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()')
    ->execute([$roomId, $me, $user['name'] ?? ($user['username'] ?? ''), $user['avatar'] ?? null]);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Last Man Standing – <?= htmlspecialchars($code) ?> · <?= APP_NAME ?></title>
    <link rel="stylesheet" href="/css/theme.css?v=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0; padding: 14px; color: #f5f0ff; font-family: system-ui, sans-serif;
            background-color: #101116;
            background-image: linear-gradient(rgba(255,255,255,.035) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.035) 1px, transparent 1px);
            background-size: 50px 50px;
        }
        .wrap { width: min(1500px, 100%); margin: 126px auto 26px; padding-bottom: 190px; }
        .lms-topbar { position: fixed; top: 58px; left: max(14px, calc((100vw - 1500px) / 2)); right: max(14px, calc((100vw - 1500px) / 2)); z-index: 50; display: flex; align-items: center; justify-content: space-between; gap: 14px; min-height: 42px; }
        .lms-identity { display: grid; gap: 4px; }
        .lms-brand { margin: 0; font-size: clamp(1.25rem, 2.4vw, 1.8rem); font-weight: 1000; line-height: .9; letter-spacing: -.06em; text-transform: uppercase; }
        .lms-brand span { color: #26d9f2; }
        .lms-round-meta { display: flex; flex-wrap: wrap; gap: 4px 12px; color: #bfc7d6; font-size: .78rem; font-weight: 750; }
        .lms-round-meta[hidden] { display: none; }
        .camera-title { color: #63e4f2; font-size: .9rem; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
        .camera-controls { display: flex; gap: 7px; }
        .lk-status { min-height: 1.3em; margin-top: 8px; color: #a7b2c7; font-size: .8rem; overflow-wrap: anywhere; }
        .lms-topbar .lk-status { margin: 0; max-width: 32%; text-align: right; }
        .lms-stage { min-width: 0; padding: 16px; border: 1px solid rgba(255,255,255,.1); border-radius: 18px; background: rgba(11,13,20,.78); box-shadow: 0 12px 32px rgba(0,0,0,.28); }
        .stage-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 0 4px 12px; border-bottom: 1px solid rgba(255,255,255,.1); }
        .stage-heading[hidden], .card[hidden] { display: none !important; }
        .stage-heading h2 { margin: 0; font-size: 1rem; }
        .muted { color: #bfc7d6; opacity: .78; }
        .card { background: linear-gradient(150deg, rgba(37,34,52,.96), rgba(19,20,29,.97)); border: 1px solid rgba(255,255,255,.12); border-radius: 14px; padding: 16px; margin: 12px 0; }
        .host-console { margin: 14px 0; padding: 15px; border: 2px solid rgba(255,209,102,.72); border-radius: 12px; background: linear-gradient(135deg, rgba(54,39,20,.96), rgba(27,22,25,.98)); box-shadow: inset 4px 0 #ffd166, 0 8px 22px rgba(0,0,0,.24); }
        .host-console-banner { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; color: #ffd166; font-size: .75rem; font-weight: 950; letter-spacing: .12em; text-transform: uppercase; }
        .host-console-banner span:first-child { padding: 5px 8px; border: 1px solid rgba(255,209,102,.45); border-radius: 6px; background: rgba(255,209,102,.1); }
        .host-console h2, .host-console h3 { margin-top: 0; }
        .host-console .btn { border-radius: 7px; }
        #setupCard.host-console-card { border: 1px solid rgba(255,209,102,.5); background: linear-gradient(155deg, rgba(40,31,27,.98), rgba(19,20,29,.98)); }
        .btn { border: 0; border-radius: 10px; padding: 11px 14px; color: #fff; background: #7b2ff7; font-weight: 800; cursor: pointer; }
        .btn:disabled { opacity: .45; cursor: not-allowed; }
        .btn.good { background: #168a54; }
        .btn.bad { background: #bd2849; }
        .btn.grey { background: #494258; }
        select, input { box-sizing: border-box; border: 1px solid rgba(255,255,255,.14); border-radius: 8px; padding: 10px; color: #f5f0ff; background: #242333; font: inherit; }
        .setup-row, .judge-row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .setup-row select { flex: 1 1 240px; }
        .teams { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; }
        .team { min-height: 126px; border: 2px solid rgba(38,217,242,.5); border-radius: 12px; padding: 12px; background: linear-gradient(145deg, rgba(19,35,48,.85), rgba(15,18,28,.94)); box-shadow: inset 0 0 18px rgba(38,217,242,.06); }
        .team.current { border-color: #ffd166; box-shadow: 0 0 18px rgba(255,209,102,.22); }
        .team.placed { opacity: .62; filter: grayscale(.55); }
        .team-name { margin-bottom: 8px; font-size: 1.15rem; font-weight: 900; overflow-wrap: anywhere; }
        .term-board { display: grid; grid-template-columns: repeat(auto-fill, minmax(76px, 1fr)); gap: 8px; }
        .term-card { position: relative; aspect-ratio: 1 / .92; overflow: hidden; border: 2px solid #35cde3; border-radius: 8px; background: linear-gradient(145deg, #1d3141, #131721); box-shadow: 0 4px 12px rgba(0,0,0,.3); }
        .term-card.revealed { border-color: #35cde3; }
        .term-card img { width: 100%; height: 100%; object-fit: cover; }
        .term-card-label { position: absolute; inset: auto 0 0; padding: 5px 3px; background: rgba(5,8,14,.86); color: #fff; font-size: .68rem; font-weight: 900; line-height: 1.15; text-align: center; text-transform: uppercase; overflow-wrap: anywhere; }
        .term-fallback { display: grid; width: 100%; height: 100%; place-items: center; background: linear-gradient(145deg,#173e4a,#17202d); color: #fff; font-size: 2rem; font-weight: 900; }
        .term-hidden { display: grid; width: 100%; height: 100%; place-items: center; background: #f7f7fa; color: #ef5961; font-size: clamp(2rem, 5vw, 4rem); font-weight: 950; text-shadow: 0 2px 0 rgba(0,0,0,.12); }
        .hearts { color: #ff5674; font-size: 1.1rem; font-weight: 900; }
        .players { display: grid; gap: 8px; }
        .player { display: grid; grid-template-columns: 1fr minmax(150px, 240px); gap: 12px; align-items: center; }
        .player select { width: 100%; }
        .prompt { font-size: clamp(1.35rem, 3vw, 2rem); font-weight: 850; }
        .last-answer { font-size: 1.2rem; font-weight: 800; }
        .answer-image { display: block; max-width: min(100%, 520px); max-height: 420px; object-fit: contain; border-radius: 12px; margin: 14px auto 0; background: #100a1d; }
        .status { min-height: 1.4em; color: #ffd166; margin-top: 10px; }
        .camera-dock { position: fixed; left: max(14px, calc((100vw - 1500px) / 2)); right: max(14px, calc((100vw - 1500px) / 2)); bottom: 0; z-index: 40; padding: 9px 12px 10px; border: 1px solid rgba(255,255,255,.18); border-bottom: 0; border-radius: 16px 16px 0 0; background: rgba(10,12,18,.94); box-shadow: 0 -12px 30px rgba(0,0,0,.45); backdrop-filter: blur(12px); }
        .camera-dock h2 { display: inline; margin: 0; font-size: 1rem; }
        .camera-heading { display: flex; align-items: center; gap: 10px; margin: 0 2px 10px; }
        .camera-heading .camera-title { margin: 0; color: #63e4f2; }
        .camera-grid { display: flex; gap: 10px; overflow-x: auto; padding-bottom: 2px; }
        .camera-card { position: relative; flex: 0 0 clamp(180px, 16vw, 240px); aspect-ratio: 16 / 9; overflow: hidden; border: 2px solid #26d9f2; border-radius: 12px; background: #171923; }
        .camera-card { cursor: zoom-in; }
        .camera-zoom { position: fixed; inset: 0; z-index: 100; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; padding: 20px; background: rgba(0,0,0,.88); backdrop-filter: blur(6px); }
        .camera-zoom[hidden] { display: none; }
        .camera-zoom-box { width: min(92vw, 1280px); }
        .camera-zoom-card { width: 100%; flex: none; cursor: default; border-width: 3px; }
        .camera-zoom-card .camera-name { font-size: clamp(1rem, 2vw, 1.3rem); }
        .camera-zoom-card .camera-stat { font-size: 1rem; padding: 6px 10px; }
        .camera-card.host { border-color: #ffd166; }
        .camera-feed { position: absolute; inset: 0; display: grid; place-items: center; background: radial-gradient(circle at top, #30314a, #11131b); }
        .camera-feed video { width: 100%; height: 100%; object-fit: cover; }
        .camera-avatar { width: 28%; aspect-ratio: 1; border-radius: 50%; object-fit: cover; }
        .camera-name { position: absolute; left: 8px; bottom: 8px; max-width: calc(100% - 44px); padding: 4px 10px; border-radius: 16px; background: rgba(10,12,18,.82); color: #fff; font-size: .82rem; font-weight: 850; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .camera-live { position: absolute; top: 8px; left: 8px; padding: 3px 7px; border-radius: 12px; background: rgba(0,0,0,.65); color: #c4c9d4; font-size: .7rem; font-weight: 900; }
        .camera-live.on { background: #168a54; color: #fff; }
        .camera-stats { position: absolute; top: 8px; right: 8px; display: flex; gap: 4px; }
        .camera-stat { padding: 3px 7px; border-radius: 12px; color: #fff; font-size: .75rem; font-weight: 950; text-shadow: 0 1px 2px rgba(0,0,0,.6); }
        .camera-stat.hearts { background: rgba(205,26,63,.94); color: #fff; }
        .camera-stat.points { background: rgba(27,31,42,.92); border: 1px solid rgba(255,209,102,.8); color: #ffd166; }
        .camera-card.current-turn { border-color: #ffd166 !important; box-shadow: 0 0 0 2px rgba(255,209,102,.65), 0 0 22px rgba(255,209,102,.48); }
        .camera-turn { position: absolute; top: 8px; left: 48px; padding: 4px 8px; border-radius: 12px; background: #ffd166; color: #17120a; font-size: .7rem; font-weight: 1000; letter-spacing: .06em; }
        body.lms-playing .lms-topbar { min-height: 34px; }
        body.lms-playing .lms-stage { padding: 0; border: 0; background: transparent; box-shadow: none; }
        body.lms-playing .stage-heading, body.lms-playing #gameCard, body.lms-playing #message { display: none !important; }
        body.lms-playing #statusCard { margin: 0; padding: 0; border: 0; background: transparent; box-shadow: none; }
        @media (max-width: 900px) {
            .lms-stage { padding: 12px; }
            .camera-card { flex-basis: clamp(165px, 20vw, 220px); }
        }
        @media (max-width: 650px) {
            body { padding: 10px; }
            .wrap { margin-top: 118px; }
            .wrap { padding-bottom: 156px; }
            .lms-topbar { top: 58px; left: 10px; right: 10px; align-items: flex-start; gap: 8px; }
            .lms-brand { font-size: 1.05rem; }
            .lms-round-meta { font-size: .68rem; }
            .lms-topbar .camera-controls { gap: 5px; }
            .lms-topbar .btn { padding: 8px 9px; font-size: .78rem; }
            .lk-status { display: none; }
            .player { grid-template-columns: 1fr; gap: 4px; }
            .judge-row .btn { flex: 1 1 42%; }
            .teams { grid-template-columns: repeat(auto-fit, minmax(135px, 1fr)); }
            .camera-dock { left: 8px; right: 8px; padding: 8px; }
            .camera-card { flex-basis: clamp(150px, 42vw, 190px); }
            .term-board { grid-template-columns: repeat(auto-fill, minmax(54px, 1fr)); gap: 5px; }
            .term-card-label { font-size: .56rem; }
        }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?php require dirname(__DIR__) . '/../modus_auswahl.php'; ?>

    <header class="lms-topbar">
        <div class="lms-identity">
            <h1 class="lms-brand">Last Man <span>Standing</span></h1>
            <div class="lms-round-meta" id="lmsRoundMeta" hidden>
                <span id="lmsCategoryLabel"></span>
                <span id="lmsTermProgress"></span>
            </div>
        </div>
        <div class="camera-controls">
            <button class="btn grey" id="camBtn" type="button">Kamera an</button>
            <button class="btn grey" id="micBtn" type="button">Mikro an</button>
        </div>
        <div class="lk-status" id="lkStatus" role="status"></div>
    </header>

    <main class="wrap">
        <section class="lms-stage">
            <div class="stage-heading" hidden>
                <span class="muted">RAUM <?= htmlspecialchars($code) ?></span>
                <h2>Last Man Standing</h2>
            </div>
            <section class="card" id="statusCard" aria-live="polite"></section>
            <section class="card" id="gameCard" hidden></section>
            <section class="card" id="setupCard" hidden></section>
            <div class="status" id="message" role="status"></div>
        </section>
        <section class="camera-dock">
            <div class="camera-heading"><span class="camera-title">LIVE · KAMERAS</span></div>
            <div class="camera-grid" id="playerCameras"></div>
        </section>
        <div class="camera-zoom" id="cameraZoom" role="dialog" aria-modal="true" aria-label="Kamera vergrößert" hidden>
            <div class="camera-zoom-box" id="cameraZoomBox"></div>
            <button class="btn grey" id="cameraZoomClose" type="button">✕ Schließen</button>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.js"></script>
    <script>
    (() => {
        const code = <?= json_encode($code) ?>;
        const isHost = <?= json_encode($isHost) ?>;
        const myId = <?= json_encode($me) ?>;
        const LK = window.LivekitClient;
        const API = '/modes/last_man_standing/lms_api.php?code=' + encodeURIComponent(code);
        const $ = id => document.getElementById(id);
        const escapeHtml = value => String(value).replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[ch]);
        const roundMeta = $('lmsRoundMeta');
        const categoryLabel = $('lmsCategoryLabel');
        const termProgress = $('lmsTermProgress');
        let state = null;
        let busy = false;
        let setupScope = null;
        let setupHearts = null;
        let cameraPlayers = [];
        let liveRoom = null;
        let zoomPlayerId = null;
        const cameraVideos = new Map();
        const audioElements = new Map();

        function errorText(error) {
            const messages = {
                category: 'Bitte wähle eine gültige Last-Man-Standing-Kategorie.',
                no_terms: 'Diese Kategorie enthält noch keine Begriffe.',
                teams: 'Für Team-Leben müssen mindestens zwei Teams aktive Spieler haben.',
                players: 'Für Spieler-Leben müssen mindestens zwei Spieler aktiv sein.',
                settings: 'Wähle Team oder Spieler und setze die Herzen auf eine Zahl von 1 bis 100.',
                stale_turn: 'Der Zug hat sich inzwischen geändert. Der Spielstand wurde aktualisiert.',
                no_turn: 'Gerade ist kein Zug offen.',
                entity_out: 'Dieser Teilnehmer hat bereits 0 Herzen und setzt aus.',
                running: 'Das Spiel läuft bereits.',
            };
            return messages[error.message] || error.message;
        }

        async function call(action, data = {}) {
            const body = new URLSearchParams({ action, code, ...data });
            const response = await fetch(API, { method: 'POST', body, cache: 'no-store', credentials: 'same-origin' });
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.error || 'request');
            return result;
        }

        function candidateEntities(scope) {
            if (scope === 'team') return state.teams;
            const playerScores = new Map((state.scoreboards.player || []).map(score => [String(score.id), Number(score.total_points)]));
            return state.players.filter(player => !player.is_host).map(player => ({
                id: player.id,
                name: player.name,
                color: '#7b2ff7',
                members: 1,
                hearts: null,
                total_points: playerScores.get(String(player.id)) || 0,
            }));
        }

        function renderTermBoard() {
            const board = $('termBoard');
            if (!board || !state) return;
            board.innerHTML = '';
            const terms = state.terms || [];
            if (!terms.length) {
                board.textContent = 'Für diese Kategorie sind keine Begriffe verfügbar.';
                return;
            }
            const gap = 8;
            const minimumTileWidth = 58;
            const columns = Math.min(
                terms.length,
                Math.ceil(Math.sqrt(terms.length)),
                Math.max(1, Math.floor((board.clientWidth + gap) / (minimumTileWidth + gap)))
            );
            const tileWidth = Math.min(240, Math.floor((board.clientWidth - gap * (columns - 1)) / columns));
            board.style.gridTemplateColumns = `repeat(${columns}, minmax(0, ${tileWidth}px))`;
            terms.forEach(term => {
                const card = document.createElement('div');
                card.className = 'term-card' + (term.revealed ? ' revealed' : '');
                card.setAttribute('aria-label', term.revealed ? term.question : 'Begriff noch verdeckt');
                if (term.revealed && term.image_url) {
                    const image = document.createElement('img');
                    image.src = term.image_url;
                    image.alt = '';
                    card.append(image);
                } else if (term.revealed) {
                    const label = document.createElement('div');
                    label.className = 'term-fallback';
                    label.textContent = '✓';
                    card.append(label);
                } else {
                    const hidden = document.createElement('div');
                    hidden.className = 'term-hidden';
                    hidden.textContent = '?';
                    card.append(hidden);
                }
                if (term.revealed) {
                    const caption = document.createElement('span');
                    caption.className = 'term-card-label';
                    caption.textContent = term.question;
                    card.append(caption);
                }
                board.append(card);
            });
        }

        function cameraStatsFor(player) {
            if (!state || player.is_host) return null;
            const scope = state.phase === 'idle' ? (setupScope || state.scope || 'team') : state.scope;
            const id = scope === 'team' ? String(player.team_id || '') : String(player.discord_id);
            if (id === '') return null;
            const entities = state.phase === 'idle' ? candidateEntities(scope) : state.entities;
            const entity = entities.find(entry => String(entry.id) === id);
            if (!entity) return null;
            const hearts = state.phase === 'idle'
                ? (Number(setupHearts) || Number(state.hearts_per_entity) || 2)
                : Number(entity.hearts);
            return { hearts, points: Number(entity.total_points || 0) };
        }

        function cameraTrackFor(player) {
            if (!liveRoom || !LK) return null;
            const participant = player.discord_id === myId
                ? liveRoom.localParticipant
                : liveRoom.remoteParticipants.get(player.discord_id);
            if (!participant) return null;
            const publication = participant.getTrackPublication(LK.Track.Source.Camera);
            return publication && publication.track && !publication.isMuted ? publication.track : null;
        }

        function dropCameraVideo(playerId, view = null) {
            for (const [key, cached] of cameraVideos) {
                const [id, size] = key.split('|');
                if (id !== playerId || (view && size !== view)) continue;
                cached.track.detach(cached.element);
                cameraVideos.delete(key);
            }
        }

        function cameraVideoFor(player, track, view) {
            const key = player.discord_id + '|' + view;
            const cached = cameraVideos.get(key);
            if (!track) {
                dropCameraVideo(player.discord_id);
                return null;
            }
            if (cached && cached.sid === track.sid) {
                cached.element.style.transform = player.discord_id === myId ? 'scaleX(-1)' : '';
                return cached.element;
            }
            if (cached) dropCameraVideo(player.discord_id, view);
            const element = track.attach();
            element.playsInline = true;
            element.muted = true;
            element.style.width = '100%';
            element.style.height = '100%';
            element.style.objectFit = 'cover';
            element.style.transform = player.discord_id === myId ? 'scaleX(-1)' : '';
            cameraVideos.set(key, { sid: track.sid, track, element });
            return element;
        }

        function buildCameraCard(player, zoomed = false) {
            const track = cameraTrackFor(player);
            const isCurrentTurn = isPlayerOnTurn(player);
            const card = document.createElement('div');
            card.className = 'camera-card' + (player.is_host ? ' host' : '') +
                (isCurrentTurn ? ' current-turn' : '') + (zoomed ? ' camera-zoom-card' : '');
            if (player.team_color && !player.is_host) card.style.borderColor = player.team_color;
            if (!zoomed) card.addEventListener('click', () => openCameraZoom(player.discord_id));

            const feed = document.createElement('div');
            feed.className = 'camera-feed';
            const video = cameraVideoFor(player, track, zoomed ? 'zoom' : 'tile');
            if (video) {
                feed.append(video);
            } else if (player.avatar_url) {
                const avatar = document.createElement('img');
                avatar.className = 'camera-avatar';
                avatar.src = player.avatar_url;
                avatar.alt = '';
                feed.append(avatar);
            } else {
                const initials = document.createElement('span');
                initials.className = 'camera-avatar';
                initials.textContent = (player.username || '?').trim().slice(0, 1).toUpperCase();
                initials.style.cssText = 'display:grid;place-items:center;background:#3b2a6b;font-size:1.6rem;font-weight:900;';
                feed.append(initials);
            }
            card.append(feed);

            const badge = document.createElement('span');
            badge.className = 'camera-live' + (track ? ' on' : '');
            badge.textContent = track ? 'LIVE' : 'OFF';
            card.append(badge);
            if (isCurrentTurn) {
                const turnBadge = document.createElement('span');
                turnBadge.className = 'camera-turn';
                turnBadge.textContent = 'DRAN';
                card.append(turnBadge);
            }

            const stats = cameraStatsFor(player);
            if (stats) {
                const statTray = document.createElement('div');
                statTray.className = 'camera-stats';
                const hearts = document.createElement('span');
                hearts.className = 'camera-stat hearts';
                hearts.textContent = '♥ ' + stats.hearts;
                const points = document.createElement('span');
                points.className = 'camera-stat points';
                points.textContent = '★ ' + stats.points;
                statTray.append(hearts, points);
                card.append(statTray);
            }

            const name = document.createElement('span');
            name.className = 'camera-name';
            name.textContent = (player.is_host ? 'Host · ' : '') + player.username;
            card.append(name);
            return card;
        }

        function isPlayerOnTurn(player) {
            if (!state || state.phase !== 'playing' || player.is_host) return false;
            const current = state.entities.find(entity => String(entity.id) === String(state.current_entity_id));
            if (!current) return false;
            if (state.scope === 'team') {
                const teamId = current.team_id === null ? current.id : current.team_id;
                return player.team_id !== null && String(player.team_id) === String(teamId);
            }
            return String(player.discord_id) === String(current.id);
        }

        function drawCameras() {
            const host = cameraPlayers.find(player => player.is_host);
            const playersCamera = $('playerCameras');
            playersCamera.innerHTML = '';
            if (host) playersCamera.append(buildCameraCard(host));

            const participants = cameraPlayers.filter(player => !player.is_host);
            participants.forEach(player => playersCamera.append(buildCameraCard(player)));
            if (!participants.length) {
                const empty = document.createElement('p');
                empty.className = 'muted';
                empty.textContent = 'Warte auf Spieler im Raum.';
                playersCamera.append(empty);
            }

            const local = liveRoom ? liveRoom.localParticipant : null;
            $('camBtn').disabled = !local;
            $('micBtn').disabled = !local;
            $('camBtn').textContent = local && local.isCameraEnabled ? 'Kamera aus' : 'Kamera an';
            $('micBtn').textContent = local && local.isMicrophoneEnabled ? 'Mikro aus' : 'Mikro an';

            const activeIds = new Set(cameraPlayers.map(player => player.discord_id));
            for (const [key, cached] of cameraVideos) {
                const [id, view] = key.split('|');
                if (!activeIds.has(id) || (view === 'zoom' && id !== zoomPlayerId)) {
                    cached.track.detach(cached.element);
                    cameraVideos.delete(key);
                }
            }
            drawCameraZoom();
        }

        function openCameraZoom(playerId) {
            zoomPlayerId = playerId;
            $('cameraZoom').hidden = false;
            drawCameraZoom();
            $('cameraZoomClose').focus();
        }

        function closeCameraZoom() {
            if (zoomPlayerId) dropCameraVideo(zoomPlayerId, 'zoom');
            zoomPlayerId = null;
            $('cameraZoom').hidden = true;
            $('cameraZoomBox').innerHTML = '';
        }

        function drawCameraZoom() {
            if (!zoomPlayerId) return;
            const player = cameraPlayers.find(entry => entry.discord_id === zoomPlayerId);
            if (!player) {
                closeCameraZoom();
                return;
            }
            const box = $('cameraZoomBox');
            box.innerHTML = '';
            box.append(buildCameraCard(player, true));
        }

        async function refreshCameraPlayers() {
            try {
                const response = await fetch('/api/players.php?code=' + encodeURIComponent(code), {
                    cache: 'no-store', credentials: 'same-origin'
                });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const players = await response.json();
                if (!Array.isArray(players)) throw new Error('Ungültige Spielerliste');
                cameraPlayers = players;
                drawCameras();
            } catch (error) {
                $('lkStatus').textContent = 'Kameraliste nicht erreichbar: ' + error.message;
            } finally {
                setTimeout(refreshCameraPlayers, 2000);
            }
        }

        function savedDeviceFlag(key) {
            try { return localStorage.getItem(key) === '1'; }
            catch (error) { return false; }
        }

        function saveDeviceFlag(key, value) {
            try { localStorage.setItem(key, value ? '1' : '0'); }
            catch (error) { $('lkStatus').textContent = 'Geräteeinstellung konnte nicht gespeichert werden.'; }
        }

        async function connectLiveKit() {
            if (!LK) {
                $('lkStatus').textContent = 'LiveKit konnte nicht geladen werden.';
                return;
            }
            try {
                const response = await fetch('/api/livekit_token.php?code=' + encodeURIComponent(code), {
                    cache: 'no-store', credentials: 'same-origin'
                });
                const data = await response.json();
                if (!response.ok || !data.token || !data.url) throw new Error(data.error || 'Kein Kamerazugang');

                liveRoom = new LK.Room({ adaptiveStream: true, dynacast: true });
                const events = LK.RoomEvent;
                for (const event of [events.ParticipantConnected, events.ParticipantDisconnected, events.TrackMuted,
                    events.TrackUnmuted, events.LocalTrackPublished, events.LocalTrackUnpublished]) {
                    liveRoom.on(event, drawCameras);
                }
                liveRoom.on(events.TrackSubscribed, (track, publication, participant) => {
                    if (track.kind === 'audio') {
                        const audio = track.attach();
                        audio.autoplay = true;
                        audio.style.display = 'none';
                        document.body.append(audio);
                        audioElements.set(participant.identity, audio);
                    }
                    drawCameras();
                });
                liveRoom.on(events.TrackUnsubscribed, (track, publication, participant) => {
                    if (track.kind === 'audio') audioElements.delete(participant.identity);
                    track.detach().forEach(element => element.remove());
                    drawCameras();
                });
                liveRoom.on(events.Reconnecting, () => { $('lkStatus').textContent = 'Kameraverbindung wird wiederhergestellt …'; });
                liveRoom.on(events.Reconnected, () => { $('lkStatus').textContent = ''; drawCameras(); });
                liveRoom.on(events.Disconnected, () => { $('lkStatus').textContent = 'Kameraverbindung getrennt.'; });

                await liveRoom.connect(data.url, data.token);
                $('lkStatus').textContent = '';
                if (savedDeviceFlag('kr_cam')) {
                    try { await liveRoom.localParticipant.setCameraEnabled(true); }
                    catch (error) { $('lkStatus').textContent = 'Kamera konnte nicht gestartet werden: ' + error.message; }
                }
                if (savedDeviceFlag('kr_mic')) {
                    try { await liveRoom.localParticipant.setMicrophoneEnabled(true); }
                    catch (error) { $('lkStatus').textContent = 'Mikrofon konnte nicht gestartet werden: ' + error.message; }
                }
                drawCameras();
            } catch (error) {
                const detail = error.message;
                if (liveRoom) liveRoom.disconnect();
                liveRoom = null;
                drawCameras();
                $('lkStatus').textContent = 'Kameraverbindung fehlgeschlagen: ' + detail;
                setTimeout(connectLiveKit, 6000);
            }
        }

        $('camBtn').addEventListener('click', async () => {
            if (!liveRoom) return;
            const enabled = !liveRoom.localParticipant.isCameraEnabled;
            try {
                await liveRoom.localParticipant.setCameraEnabled(enabled);
                saveDeviceFlag('kr_cam', enabled);
                drawCameras();
            } catch (error) {
                $('lkStatus').textContent = 'Kamera konnte nicht geändert werden: ' + error.message;
            }
        });
        $('micBtn').addEventListener('click', async () => {
            if (!liveRoom) return;
            const enabled = !liveRoom.localParticipant.isMicrophoneEnabled;
            try {
                await liveRoom.localParticipant.setMicrophoneEnabled(enabled);
                saveDeviceFlag('kr_mic', enabled);
                drawCameras();
            } catch (error) {
                $('lkStatus').textContent = 'Mikrofon konnte nicht geändert werden: ' + error.message;
            }
        });
        $('cameraZoomClose').addEventListener('click', closeCameraZoom);
        $('cameraZoom').addEventListener('click', event => {
            if (event.target === $('cameraZoom')) closeCameraZoom();
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && zoomPlayerId) closeCameraZoom();
        });
        document.addEventListener('click', () => {
            if (liveRoom) liveRoom.startAudio().catch(error => {
                $('lkStatus').textContent = 'Audio konnte nicht gestartet werden: ' + error.message;
            });
        });
        window.addEventListener('resize', renderTermBoard);

        function render() {
            if (setupScope === null) setupScope = state.scope || 'team';
            if (setupHearts === null) setupHearts = String(state.hearts_per_entity || 2);
            document.body.classList.toggle('lms-playing', state.phase === 'playing');
            const terms = state.terms || [];
            const revealedCount = terms.filter(term => term.revealed).length;
            categoryLabel.textContent = state.category || '';
            termProgress.textContent = terms.length ? revealedCount + ' / ' + terms.length + ' Sachen gesagt' : '';
            roundMeta.hidden = !state.category;

            const status = $('statusCard');
            const game = $('gameCard');
            const setup = $('setupCard');
            const stageHeading = document.querySelector('.stage-heading');
            if (state.phase === 'idle') {
                status.hidden = true;
                if (stageHeading) stageHeading.hidden = true;
            } else {
                status.hidden = false;
                if (stageHeading) stageHeading.hidden = state.phase !== 'finished';
                status.innerHTML = '<div class="term-board" id="termBoard"></div>';
                renderTermBoard();
            }
            setup.hidden = state.phase !== 'idle';
            game.hidden = state.phase !== 'finished';

            if (state.phase === 'idle') {
                setup.innerHTML = '<h2>Warte auf den Host</h2>';
                return;
            }

            if (state.phase === 'finished') {
                const allTermsRevealed = terms.length > 0 && terms.every(term => term.revealed);
                game.innerHTML = '<h2>🏆 ' + escapeHtml(state.winner || 'Runde beendet') + '</h2>' +
                    '<p>' + (allTermsRevealed
                        ? 'Alle ' + terms.length + ' Sachen gesagt.'
                        : state.winner
                            ? 'Letzter aktiver Teilnehmer: +' + state.round_size + ' Punkte.'
                            : 'Alle Teilnehmer haben 0 Herzen erreicht.') + '</p>' +
                    '<p>Letzter Begriff: ' + escapeHtml(state.last ? state.last.answer : '–') + '</p>' +
                    (isHost ? '<p>Die nächste Runde und Gesamtpunkte verwaltest du im Host-Control.</p>' +
                        '<a class="btn" href="/modes/host_control.php?code=' + encodeURIComponent(code) + '">Host-Control öffnen</a>' : '');
            }
            drawCameras();
        }

        async function run(action) {
            if (busy) return;
            busy = true;
            $('message').textContent = '';
            try { await action(); await refresh(); }
            catch (error) { $('message').textContent = 'Aktion fehlgeschlagen: ' + errorText(error); }
            finally { busy = false; }
        }

        async function refresh() {
            try {
                const response = await fetch(API + '&action=state', { cache: 'no-store', credentials: 'same-origin' });
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.error || 'state');
                state = result;
                render();
            } catch (error) {
                $('message').textContent = 'Verbindung zum Spiel fehlgeschlagen: ' + errorText(error);
            }
        }

        refresh();
        refreshCameraPlayers();
        connectLiveKit();
        setInterval(refresh, 2000);
        window.addEventListener('beforeunload', () => {
            if (liveRoom) liveRoom.disconnect();
            for (const audio of audioElements.values()) audio.remove();
            for (const video of cameraVideos.values()) video.track.detach(video.element);
        });
    })();
    </script>
    <?= mode_redirect_script('last_man_standing') ?>
</body>
</html>
