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
        .team.out { opacity: .48; filter: grayscale(1); }
        .team-name { font-size: 1.15rem; font-weight: 800; }
        .hearts { color: #ff5674; font-size: 1.5rem; letter-spacing: 3px; }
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
        <div class="muted">Raum <?= htmlspecialchars($code) ?> · Teams wechseln sich ab. Bei einer falschen Antwort verliert das Team 2 Herzen.</div>
        <section class="card" id="statusCard" aria-live="polite"></section>
        <section class="card" id="gameCard" hidden></section>
        <section class="card" id="setupCard" hidden></section>
        <div class="status" id="message" role="status"></div>
    </main>

    <script>
    (() => {
        const code = <?= json_encode($code) ?>;
        const myId = <?= json_encode($me) ?>;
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

        function errorText(error) {
            const messages = {
                category: 'Bitte wähle eine gültige Last-Man-Standing-Kategorie.',
                no_terms: 'Diese Kategorie enthält noch keine Begriffe.',
                teams: 'Mindestens zwei Teams brauchen aktive Spieler. Weise die Spieler zuerst Teams zu.',
                stale_turn: 'Der Zug hat sich inzwischen geändert. Der Spielstand wurde aktualisiert.',
                no_turn: 'Gerade ist kein Zug offen.',
                team_out: 'Dieses Team ist bereits ausgeschieden.',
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

        function hearts(count) {
            if (count === null) return 'Noch nicht gestartet';
            return '<span class="hearts">' + '♥'.repeat(count) + '♡'.repeat(Math.max(0, 2 - count)) + '</span>';
        }

        function renderTeams() {
            const list = $('teamList');
            if (!list) return;
            list.innerHTML = state.teams.map(team => {
                const out = team.hearts !== null && team.hearts <= 0;
                return '<div class="team' + (team.is_current ? ' current' : '') + (out ? ' out' : '') + '" style="border-color:' + escapeHtml(team.color) + '">' +
                    '<div class="team-name">' + escapeHtml(team.name) + '</div>' +
                    '<div>' + hearts(team.hearts) + '</div>' +
                    '<div class="muted">' + team.members + ' aktive Spieler</div></div>';
            }).join('') || '<p>Noch keine Teams im Raum.</p>';
        }

        function renderPlayers() {
            const list = $('playerList');
            if (!list || !isHost || state.phase !== 'idle' || !state.players.length) return;
            list.innerHTML = state.players.map(player => {
                const name = escapeHtml(player.name) + (player.is_host ? ' (Host)' : '');
                if (player.is_host) return '<div class="player"><span>' + name + '</span><span class="muted">Host spielt nicht in einem Team.</span></div>';
                const options = ['<option value="">Kein Team</option>'].concat(state.teams.map(team =>
                    '<option value="' + team.id + '"' + (player.team_id === team.id ? ' selected' : '') + '>' + escapeHtml(team.name) + '</option>'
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

        function render() {
            const oldInput = $('answerInput');
            const inputHadFocus = oldInput && document.activeElement === oldInput;
            const selectionStart = oldInput ? oldInput.selectionStart : null;
            const selectionEnd = oldInput ? oldInput.selectionEnd : null;
            if (oldInput) draftAnswer = oldInput.value;
            const activeTurn = state.phase === 'playing' ? state.turn_no + ':' + state.current_team_id : '';
            if (draftTurn !== activeTurn) {
                draftTurn = activeTurn;
                draftAnswer = '';
            }

            const status = $('statusCard');
            const game = $('gameCard');
            const setup = $('setupCard');
            status.innerHTML = '<div class="teams" id="teamList"></div>';
            renderTeams();
            setup.hidden = state.phase !== 'idle';
            game.hidden = state.phase === 'idle';

            if (state.phase === 'idle') {
                if (isHost) {
                    const categoryOptions = ['<option value="">Kategorie auswählen …</option>'].concat(state.categories.map(category =>
                        '<option value="' + category.id + '"' + (Number(category.terms) < 1 ? ' disabled' : '') + '>' + escapeHtml(category.name) + ' (' + category.terms + ' Begriffe)</option>'
                    )).join('');
                    const hasTerms = state.categories.some(category => Number(category.terms) > 0);
                    setup.innerHTML = '<h2>Spiel vorbereiten</h2><p>Jedes Team startet mit 2 Herzen. Eine falsche Antwort kostet 2 Herzen.</p>' +
                        '<div class="setup-row"><select id="categorySelect">' + categoryOptions + '</select>' +
                        '<button class="btn" id="startGame" type="button" ' + (hasTerms ? '' : 'disabled') + '>Spiel starten</button>' +
                        '<a class="btn grey" href="/shared/fragen/fragen.php?modus=last_man_standing">Begriffe &amp; Bilder verwalten</a></div>' +
                        '<h3>Spieler den Teams zuordnen</h3><div class="players" id="playerList"></div>' +
                        '<p class="muted">Zum Start müssen mindestens zwei Teams aktive Spieler haben. Weise Spieler hier einem Team zu. Teamnamen kannst du vor dem Spiel im Hostmenü ändern: kurz zum Punkte-Board wechseln, Namen anpassen und danach Last Man Standing wieder auswählen.</p>';
                    renderPlayers();
                    const start = $('startGame');
                    if (start) start.addEventListener('click', async () => {
                        const categoryId = $('categorySelect').value;
                        if (!categoryId) { $('message').textContent = 'Bitte zuerst eine Kategorie wählen.'; return; }
                        await run(() => call('start', { category_id: categoryId }));
                    });
                } else {
                    setup.innerHTML = '<h2>Warte auf den Host</h2><p>Der Host stellt die Teams zusammen und startet die Runde.</p>';
                }
                return;
            }

            if (state.phase === 'finished') {
                game.innerHTML = '<h2>🏆 ' + escapeHtml(state.winner || 'Kein Gewinner') + ' gewinnt!</h2>' +
                    '<p>Letzter Begriff: ' + escapeHtml(state.last ? state.last.answer : '–') + '</p>' +
                    (isHost ? '<button class="btn" id="resetGame" type="button">Neues Spiel vorbereiten</button>' : '');
                $('resetGame')?.addEventListener('click', () => run(() => call('reset')));
            } else {
                const current = state.teams.find(team => team.id === state.current_team_id);
                let lastHtml = '';
                if (state.last) {
                    lastHtml = '<section class="card"><div class="muted">' + escapeHtml(state.last.team || 'Team') + ' · ' +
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
                    (isHost ? '<button class="btn grey" id="resetGame" type="button">Spiel zurücksetzen</button>' : '');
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
                        team_id: String(state.current_team_id)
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
