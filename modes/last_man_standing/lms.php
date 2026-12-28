<?php
// Last Man Standing: Teams nennen Begriffe zu einer Oberkategorie, falsche Antwort kostet zwei Herzen.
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
        body { margin: 0; padding: 18px; background: #1f1438; color: #f5f0ff; font-family: system-ui, sans-serif; }
        .wrap { max-width: 1050px; margin: 88px auto 40px; }
        h1 { margin: 0 0 6px; }
        .muted { opacity: .75; }
        .card { background: rgba(255,255,255,.07); border: 1px solid rgba(255,255,255,.12); border-radius: 16px; padding: 18px; margin: 14px 0; }
        .btn { border: 0; border-radius: 10px; padding: 11px 16px; color: #fff; background: #7b2ff7; font-weight: 800; cursor: pointer; }
        .btn:disabled { opacity: .45; cursor: not-allowed; }
        .btn.good { background: #168a54; }
        .btn.bad { background: #bd2849; }
        .btn.grey { background: #494258; }
        select, input { box-sizing: border-box; border: 0; border-radius: 8px; padding: 10px; font: inherit; }
        .setup-row, .judge-row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .setup-row select { flex: 1 1 240px; }
        .teams { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 10px; }
        .team { border: 2px solid rgba(255,255,255,.18); border-radius: 12px; padding: 12px; }
        .team.current { border-color: #ffd166; box-shadow: 0 0 0 2px rgba(255,209,102,.2); }
        .team.placed { opacity: .72; }
        .team-name { font-size: 1.15rem; font-weight: 800; }
        .hearts { color: #ff5674; font-size: 1.1rem; font-weight: 800; }
        .scores { overflow-x: auto; }
        .scores table { width: 100%; border-collapse: collapse; }
        .scores th, .scores td { padding: 8px; border-bottom: 1px solid rgba(255,255,255,.12); text-align: left; }
        .players { display: grid; gap: 8px; }
        .player { display: grid; grid-template-columns: 1fr minmax(150px, 240px); gap: 12px; align-items: center; }
        .player select { width: 100%; }
        .prompt { font-size: clamp(1.35rem, 3vw, 2rem); font-weight: 850; }
        .last-answer { font-size: 1.2rem; font-weight: 800; }
        .answer-image { display: block; max-width: min(100%, 520px); max-height: 420px; object-fit: contain; border-radius: 12px; margin: 14px auto 0; background: #100a1d; }
        .status { min-height: 1.4em; color: #ffd166; margin-top: 10px; }
        @media (max-width: 600px) {
            body { padding: 12px; }
            .wrap { margin-top: 86px; }
            .player { grid-template-columns: 1fr; gap: 4px; }
            .judge-row .btn { flex: 1 1 42%; }
        }
    </style>
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?php require dirname(__DIR__) . '/../modus_auswahl.php'; ?>

    <main class="wrap">
        <h1>Last Man Standing</h1>
        <div class="muted" id="gameDescription">Raum <?= htmlspecialchars($code) ?></div>
        <section class="card" id="statusCard" aria-live="polite"></section>
        <section class="card" id="gameCard" hidden></section>
        <section class="card" id="setupCard" hidden></section>
        <div class="status" id="message" role="status"></div>
    </main>

    <script>
    (() => {
        const code = <?= json_encode($code) ?>;
        const isHost = <?= json_encode($isHost) ?>;
        const API = '/modes/last_man_standing/lms_api.php?code=' + encodeURIComponent(code);
        const $ = id => document.getElementById(id);
        const escapeHtml = value => String(value).replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[ch]);
        let state = null;
        let busy = false;
        let draftAnswer = '';
        let draftTurn = '';
        let setupScope = null;
        let setupHearts = null;
        let setupCategory = '';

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

        function entitiesForDisplay(scope) {
            return state.phase === 'idle' ? candidateEntities(scope) : state.entities;
        }

        function renderEntities(scope) {
            const list = $('entityList');
            if (!list) return;
            const entities = entitiesForDisplay(scope);
            const initialHearts = state.phase === 'idle'
                ? (Number(setupHearts) || Number(state.hearts_per_entity) || 2)
                : Number(state.hearts_per_entity);
            list.innerHTML = entities.map(entity => {
                const placed = entity.hearts === 0;
                const heartText = entity.hearts === null
                    ? 'Startet mit ' + initialHearts + ' ♥'
                    : entity.hearts + ' / ' + initialHearts + ' ♥';
                const placement = entity.round_points === null || entity.round_points === undefined
                    ? (entity.zero_order ? 'Platz ' + entity.zero_order + ' vorgemerkt' : '')
                    : 'Runde: +' + entity.round_points + ' Punkte';
                return '<div class="team' + (entity.is_current ? ' current' : '') + (placed ? ' placed' : '') +
                    '" style="border-color:' + escapeHtml(entity.color || '#7b2ff7') + '">' +
                    '<div class="team-name">' + escapeHtml(entity.name) + '</div>' +
                    '<div class="hearts">' + escapeHtml(heartText) + '</div>' +
                    '<div class="muted">Gesamt: ' + Number(entity.total_points || 0) + ' Punkte' +
                    (placement ? ' · ' + escapeHtml(placement) : '') + '</div>' +
                    (scope === 'team' ? '<div class="muted">' + Number(entity.members || 0) + ' aktive Spieler</div>' : '') +
                    (placed ? '<div class="muted">Setzt ab jetzt aus</div>' : '') + '</div>';
            }).join('') || '<p>Noch keine Teilnehmer verfügbar.</p>';
        }

        function renderScoreboard(scope) {
            const list = $('scoreboard');
            if (!list) return;
            const scores = state.scoreboards[scope] || [];
            const roundPlaces = new Map((state.phase === 'idle' ? [] : state.entities)
                .filter(entity => entity.round_points !== null && entity.round_points !== undefined)
                .map(entity => [String(entity.id), Number(entity.round_points)]));
            list.innerHTML = '<h3>Gesamtpunkte (' + (scope === 'team' ? 'Teams' : 'Spieler') + ')</h3>' +
                (scores.length ? '<table><thead><tr><th>Teilnehmer</th><th>Rundenpunkte</th><th>Gesamt</th></tr></thead><tbody>' +
                    scores.map(score => '<tr><td>' + escapeHtml(score.name) + '</td><td>' +
                        (roundPlaces.has(String(score.id)) ? roundPlaces.get(String(score.id)) : '–') +
                        '</td><td><strong>' + Number(score.total_points) + '</strong></td></tr>').join('') +
                    '</tbody></table>' : '<p class="muted">Noch keine Punkte. Die Rundenergebnisse werden hier addiert.</p>');
        }

        function renderPlayers() {
            const list = $('playerList');
            if (!list || !isHost || state.phase !== 'idle') return;
            const heading = $('participantHeading');
            if (heading) heading.textContent = setupScope === 'team' ? 'Spieler den Teams zuordnen' : 'Aktive Einzelspieler';
            if (setupScope === 'player') {
                const participants = state.players.filter(player => !player.is_host);
                list.innerHTML = participants.length
                    ? '<p class="muted">Im Spielermodus ist jede aktive Person außer dem Host ein eigener Teilnehmer; der Host moderiert.</p>' +
                        participants.map(player => '<div>' + escapeHtml(player.name) + '</div>').join('')
                    : '<p class="muted">Warte auf aktive Spieler.</p>';
                return;
            }
            if (!state.players.length) {
                list.innerHTML = '<p class="muted">Warte auf Spieler im Raum.</p>';
                return;
            }
            list.innerHTML = state.players.map(player => {
                const name = escapeHtml(player.name) + (player.is_host ? ' (Host)' : '');
                if (player.is_host) return '<div class="player"><span>' + name + '</span><span class="muted">Host spielt nicht in einem Team.</span></div>';
                const options = ['<option value="">Kein Team</option>'].concat(state.teams.map(team =>
                    '<option value="' + escapeHtml(team.id) + '"' + (player.team_id === Number(team.id) ? ' selected' : '') + '>' + escapeHtml(team.name) + '</option>'
                )).join('');
                return '<label class="player"><span>' + name + '</span><select data-player="' + escapeHtml(player.id) + '">' + options + '</select></label>';
            }).join('');
            list.querySelectorAll('select[data-player]').forEach(select => select.addEventListener('change', async () => {
                try {
                    await fetch('/modes/board/team.php', {
                        method: 'POST', credentials: 'same-origin',
                        body: new URLSearchParams({ code, discord_id: select.dataset.player, team_id: select.value || '0' })
                    }).then(async response => {
                        const result = await response.json();
                        if (!response.ok || !result.ok) throw new Error(result.error || 'team');
                    });
                    await refresh();
                } catch (error) {
                    $('message').textContent = 'Team-Zuordnung fehlgeschlagen: ' + errorText(error);
                }
            }));
        }

        function updateSetupView() {
            if (!state || state.phase !== 'idle') return;
            renderEntities(setupScope);
            renderScoreboard(setupScope);
            renderPlayers();
            const info = $('modeInfo');
            if (info) {
                info.textContent = setupScope === 'team'
                    ? 'Teams wechseln sich ab; ein Fehler kostet 2 Herzen. Bei 0 setzt das Team aus und erhält Punkte für seinen Platz.'
                    : 'Jede aktive Person spielt einzeln; ein Fehler kostet 2 Herzen. Bei 0 setzt sie aus und erhält Punkte für ihren Platz.';
            }
            $('gameDescription').textContent = 'Raum ' + code + ' · ' +
                (setupScope === 'team' ? 'Teammodus' : 'Spielermodus') +
                ' · ' + (Number(setupHearts) || Number(state.hearts_per_entity) || 2) + ' Herzen je ' +
                (setupScope === 'team' ? 'Team' : 'Spieler') + ' · falsche Antwort: −2 Herzen';
        }

        function render() {
            const oldInput = $('answerInput');
            const inputHadFocus = oldInput && document.activeElement === oldInput;
            const selectionStart = oldInput ? oldInput.selectionStart : null;
            const selectionEnd = oldInput ? oldInput.selectionEnd : null;
            if (oldInput) draftAnswer = oldInput.value;
            if ($('scopeSelect')) setupScope = $('scopeSelect').value;
            if ($('heartCount')) setupHearts = $('heartCount').value;
            if ($('categorySelect')) setupCategory = $('categorySelect').value;
            if (setupScope === null) setupScope = state.scope || 'team';
            if (setupHearts === null) setupHearts = String(state.hearts_per_entity || 2);

            const activeTurn = state.phase === 'playing' ? state.turn_no + ':' + state.current_entity_id : '';
            if (draftTurn !== activeTurn) {
                draftTurn = activeTurn;
                draftAnswer = '';
            }

            const status = $('statusCard');
            const game = $('gameCard');
            const setup = $('setupCard');
            status.innerHTML = '<div class="teams" id="entityList"></div><div class="scores" id="scoreboard"></div>';
            const displayScope = state.phase === 'idle' ? setupScope : state.scope;
            renderEntities(displayScope);
            renderScoreboard(displayScope);
            setup.hidden = state.phase !== 'idle';
            game.hidden = state.phase === 'idle';
            $('gameDescription').textContent = 'Raum ' + code + ' · ' +
                (displayScope === 'team' ? 'Teammodus' : 'Spielermodus') +
                ' · ' + state.hearts_per_entity + ' Herzen je ' +
                (displayScope === 'team' ? 'Team' : 'Spieler') + ' · falsche Antwort: −2 Herzen';

            if (state.phase === 'idle') {
                if (isHost) {
                    const categoryOptions = ['<option value="">Kategorie auswählen …</option>'].concat(state.categories.map(category =>
                        '<option value="' + category.id + '"' + (String(category.id) === setupCategory ? ' selected' : '') +
                            (Number(category.terms) < 1 ? ' disabled' : '') + '>' + escapeHtml(category.name) + ' (' + category.terms + ' Begriffe)</option>'
                    )).join('');
                    const hasTerms = state.categories.some(category => Number(category.terms) > 0);
                    setup.innerHTML = '<h2>Spiel vorbereiten</h2>' +
                        '<div class="setup-row"><label>Wertung für <select id="scopeSelect">' +
                            '<option value="team"' + (setupScope === 'team' ? ' selected' : '') + '>Teams</option>' +
                            '<option value="player"' + (setupScope === 'player' ? ' selected' : '') + '>Spieler einzeln</option>' +
                        '</select></label><label>Herzen je Teilnehmer <input id="heartCount" type="number" min="1" max="100" value="' + escapeHtml(setupHearts) + '"></label></div>' +
                        '<p id="modeInfo" class="muted"></p>' +
                        '<div class="setup-row"><select id="categorySelect">' + categoryOptions + '</select>' +
                        '<button class="btn" id="startGame" type="button" ' + (hasTerms ? '' : 'disabled') + '>Spiel starten</button>' +
                        '<a class="btn grey" href="/shared/fragen/fragen.php?modus=last_man_standing">Begriffe &amp; Bilder verwalten</a></div>' +
                        '<h3 id="participantHeading"></h3><div class="players" id="playerList"></div>' +
                        '<p class="muted">Bei 0 Herzen setzt der Teilnehmer aus, wird aber nicht aus der Wertung entfernt. Wer zuerst 0 erreicht, bekommt 1 Punkt, danach 2 usw.; der letzte aktive Teilnehmer erhält die höchste Platzpunktzahl. Die Punkte werden über mehrere Runden addiert.</p>' +
                        '<button class="btn grey" id="resetScores" type="button">Gesamtpunkte zurücksetzen</button>';
                    $('scopeSelect').addEventListener('change', () => {
                        setupScope = $('scopeSelect').value;
                        updateSetupView();
                    });
                    $('heartCount').addEventListener('input', () => { setupHearts = $('heartCount').value; });
                    $('categorySelect').addEventListener('change', () => { setupCategory = $('categorySelect').value; });
                    $('startGame').addEventListener('click', async () => {
                        const categoryId = $('categorySelect').value;
                        if (!categoryId) { $('message').textContent = 'Bitte zuerst eine Kategorie wählen.'; return; }
                        await run(() => call('start', {
                            category_id: categoryId,
                            scope: setupScope,
                            hearts_per_entity: setupHearts
                        }));
                    });
                    $('resetScores').addEventListener('click', async () => {
                        if (window.confirm('Alle Last-Man-Standing-Gesamtpunkte dieses Raums zurücksetzen?')) {
                            await run(() => call('reset_scores'));
                        }
                    });
                    updateSetupView();
                } else {
                    setup.innerHTML = '<h2>Warte auf den Host</h2><p>Der Host stellt die Runde ein und startet das Spiel.</p>';
                }
                return;
            }

            if (state.phase === 'finished') {
                game.innerHTML = '<h2>🏆 ' + escapeHtml(state.winner || 'Runde beendet') + '</h2>' +
                    '<p>' + (state.winner
                        ? 'Letzter aktiver Teilnehmer: +' + state.round_size + ' Punkte.'
                        : 'Alle Teilnehmer haben 0 Herzen erreicht.') + '</p>' +
                    '<p>Letzter Begriff: ' + escapeHtml(state.last ? state.last.answer : '–') + '</p>' +
                    (isHost ? '<button class="btn" id="resetGame" type="button">Nächste Runde vorbereiten</button> ' +
                        '<button class="btn grey" id="resetFinishedScores" type="button">Gesamtpunkte zurücksetzen</button>' : '');
                $('resetGame')?.addEventListener('click', () => run(() => call('reset')));
                $('resetFinishedScores')?.addEventListener('click', async () => {
                    if (window.confirm('Alle Last-Man-Standing-Gesamtpunkte dieses Raums zurücksetzen?')) {
                        await run(() => call('reset_scores'));
                    }
                });
            } else {
                const current = state.entities.find(entity => entity.id === state.current_entity_id);
                let lastHtml = '';
                if (state.last) {
                    lastHtml = '<section class="card"><div class="muted">' + escapeHtml(state.last.name || 'Teilnehmer') + ' · ' +
                        (state.last.correct ? '✅ richtig' : '❌ falsch') + '</div><div class="last-answer">' + escapeHtml(state.last.answer) + '</div>' +
                        (state.last.image_url && state.last.correct ? '<img class="answer-image" src="' + escapeHtml(state.last.image_url) + '" alt="' + escapeHtml(state.last.answer) + '">' : '') + '</section>';
                }
                game.innerHTML = '<h2>Kategorie: ' + escapeHtml(state.category || '–') + '</h2>' +
                    '<div class="prompt" style="color:' + escapeHtml(current ? current.color : '#fff') + '">🎯 Dran: ' + escapeHtml(current ? current.name : '–') + '</div>' +
                    '<p class="muted">Nennt einen passenden Begriff. Der Host trägt ihn ein und bewertet ihn.</p>' +
                    (isHost ? '<div id="answerForm"><div class="judge-row"><input id="answerInput" maxlength="200" placeholder="Genannter Begriff" style="flex:1 1 260px">' +
                        '<button class="btn good" type="button" data-correct="1">Richtig</button>' +
                        '<button class="btn bad" type="button" data-correct="0">Falsch (−2 ♥)</button></div></div>' : '<p>Wartet, bis der Host den genannten Begriff bewertet.</p>') +
                    lastHtml +
                    (isHost ? '<button class="btn grey" id="resetGame" type="button">Runde zurücksetzen</button>' : '');
                const form = $('answerForm');
                const answerInput = $('answerInput');
                if (answerInput) {
                    answerInput.value = draftAnswer;
                    answerInput.addEventListener('input', () => { draftAnswer = answerInput.value; });
                    if (inputHadFocus) {
                        answerInput.focus();
                        if (selectionStart !== null && selectionEnd !== null) answerInput.setSelectionRange(selectionStart, selectionEnd);
                    }
                }
                if (form) form.querySelectorAll('button[data-correct]').forEach(button => button.addEventListener('click', () =>
                    run(() => call('mark', {
                        answer: $('answerInput').value.trim(),
                        correct: button.dataset.correct,
                        turn_no: String(state.turn_no),
                        entity_id: String(state.current_entity_id)
                    }))
                ));
                $('resetGame')?.addEventListener('click', () => run(() => call('reset')));
            }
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
        setInterval(refresh, 2000);
    })();
    </script>
    <?= mode_redirect_script('last_man_standing') ?>
</body>
</html>
