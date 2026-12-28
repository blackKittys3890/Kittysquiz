<?php
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/i18n.php';
require_once __DIR__ . '/host_settings_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$code = strtoupper((string)($_GET['code'] ?? ''));
$room = hs_q('SELECT id, code, host_id, mode FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) { http_response_code(404); exit('Raum nicht gefunden.'); }
if (!kr_room_is_host((int)$room['id'], (string)$user['id'], (string)$room['host_id'])) {
    http_response_code(403);
    exit('Nur Hosts können die Steuerseite öffnen.');
}
$isHost = true;

$modeUrl = hs_mode_urls()[$room['mode']] ?? hs_mode_urls()['points'];
$displayUrl = $modeUrl . '?code=' . urlencode($code) . '&host_display=1';
$controlUrl = $modeUrl . '?code=' . urlencode($code) . '&host_control_frame=1';
$isBoard = in_array($room['mode'], ['points', 'schnellmodus'], true);
$pageTitle = t($isBoard ? 'hm.fragensteuerung' : 'hm.steuerung_titel', ['code' => $code]);
?>
<!DOCTYPE html>
<html lang="<?= kr_lang() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <style>
        html, body { height: 100%; margin: 0; background: #160f27; color: #fff; font: 15px system-ui, sans-serif; }
        header { display: flex; align-items: center; gap: 12px; padding: 10px 16px; background: #24183a; }
        header h1 { margin: 0; font-size: 18px; flex: 1; }
        header a { color: #fff; background: #6d28d9; padding: 8px 12px; border-radius: 8px; text-decoration: none; font-weight: 700; }
        .mode-switch-box.host-control-mode { position: static; z-index: auto; background: transparent; padding: 0; border: 0; box-shadow: none; }
        .mode-switch-box.host-control-mode > span { font-size: 12px; white-space: nowrap; }
        .mode-switch-box.host-control-mode button.mode-open { background: #6d28d9; padding: 8px 12px; border-radius: 8px; white-space: nowrap; }
        iframe { width: 100%; height: calc(100% - 52px); border: 0; }
        .board-control { max-width: 1440px; margin: 0 auto; padding: 18px; }
        .hint { margin: 0 0 14px; color: #c8bddc; }
        .toolbar { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; }
        .toolbar select, .category select { padding: 9px 12px; border: 1px solid #554476; border-radius: 8px; background: #251a3c; color: #fff; }
        #controlStatus { color: #ffc857; }
        .categories { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; align-items: start; }
        .category { background: #211832; border: 1px solid #44345f; border-radius: 12px; padding: 14px; }
        .category h2 { font-size: 18px; margin: 0 0 10px; color: #f5b942; }
        .category select { width: 100%; margin-bottom: 10px; }
        .points { border-top: 1px solid #44345f; padding: 8px 0; }
        .points summary { cursor: pointer; font-weight: 700; }
        .question-list { display: grid; gap: 6px; margin-top: 8px; }
        .question-choice, .control-button { border: 0; border-radius: 8px; padding: 9px 11px; background: #38285a; color: #fff; cursor: pointer; text-align: left; }
        .question-choice:hover, .control-button:hover { filter: brightness(1.2); }
        .question-choice:disabled, .control-button:disabled { opacity: .48; cursor: not-allowed; }
        .active-question { margin: 0 0 16px; padding: 16px; border: 2px solid #f5b942; border-radius: 12px; background: #211832; }
        .active-question h2 { margin: 0 0 8px; }
        .active-question p { white-space: pre-wrap; line-height: 1.5; }
        .active-question .answer { color: #a7f3b3; }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .control-button.primary { background: #16834b; font-weight: 700; }
        .control-button.danger { background: #9c2c42; }
        .empty { color: #bcb3d6; }
        .hm-open { top: 62px; right: 12px; }
        @media (max-width: 600px) {
            header { padding: 10px; }
            header h1 { font-size: 15px; }
            header a { padding: 7px 8px; font-size: 13px; }
            .mode-switch-box.host-control-mode > span { display: none; }
            .mode-switch-box.host-control-mode button.mode-open { padding: 7px 8px; font-size: 13px; }
            .board-control { padding: 12px; }
        }
    </style>
</head>
<body>
    <header>
        <h1><?= htmlspecialchars($pageTitle) ?></h1>
        <?php require dirname(__DIR__) . '/modus_auswahl.php'; ?>
        <a href="<?= htmlspecialchars($displayUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener"><?= t('hm.spielfeld_oeffnen') ?></a>
    </header>
    <?php if ($isBoard): ?>
    <main class="board-control">
        <p class="hint"><?= htmlspecialchars(t('hm.frage_hinweis')) ?></p>
        <div class="toolbar">
            <label for="roundSelect"><?= htmlspecialchars(t('hm.runde')) ?></label>
            <select id="roundSelect"></select>
            <span id="controlStatus" role="status"><?= htmlspecialchars(t('hm.frage_laden')) ?></span>
        </div>
        <section id="activeQuestion" class="active-question" hidden></section>
        <div id="questionGrid" class="categories"></div>
    </main>
    <?php
    $_GET['host_control_frame'] = '1';
    require __DIR__ . '/host_menu.php';
    ?>
    <script>
    (function () {
        const code = <?= json_encode($code) ?>;
        const singleRound = <?= json_encode($room['mode'] === 'schnellmodus') ?>;
        const TX = <?= json_encode(t_gruppe('hm.')) ?>;
        const apiUrl = '/modes/board/board_api.php?code=' + encodeURIComponent(code);
        const grid = document.getElementById('questionGrid');
        const activeBox = document.getElementById('activeQuestion');
        const roundSelect = document.getElementById('roundSelect');
        const status = document.getElementById('controlStatus');
        const pointsByRound = { 1: [100, 200, 300, 500], 2: [200, 400, 600, 1000] };
        let state = null;
        let questionPool = [];
        let poolSignature = '';
        let working = false;

        const node = (tag, cls, text) => {
            const el = document.createElement(tag);
            if (cls) el.className = cls;
            if (text !== undefined) el.textContent = text;
            return el;
        };

        async function send(action, values) {
            if (working) return false;
            working = true;
            status.textContent = '';
            try {
                const body = new URLSearchParams(Object.assign({ code, action }, values || {}));
                const response = await fetch('/modes/board/board_api.php', { method: 'POST', body, cache: 'no-store' });
                const result = await response.json();
                if (!response.ok || result.ok === false) {
                    const error = result.error || '';
                    status.textContent = error === 'busy' ? TX.frage_offen
                        : error === 'played' ? TX.bereits_gespielt
                        : error === 'slot' ? TX.kategorie_fehlt
                        : (error || TX.fehler);
                    return false;
                }
                await refresh();
                return true;
            } catch (e) {
                status.textContent = TX.fehler;
                return false;
            } finally {
                working = false;
            }
        }

        async function refreshPool() {
            if (!state) return;
            const signature = String(state.round) + ':' + (state.board || [])
                .map(item => Number(item.slot) + '=' + Number(item.category_id)).join(',');
            if (signature === poolSignature) return;
            const response = await fetch(apiUrl + '&action=question_pool', { cache: 'no-store' });
            if (!response.ok) throw new Error('question_pool');
            const data = await response.json();
            questionPool = data.questions || [];
            poolSignature = signature;
        }

        function renderRound() {
            roundSelect.replaceChildren();
            const maxRound = singleRound ? 1 : (Number(state.maxRound) || 1);
            roundSelect.hidden = maxRound < 2;
            for (let round = 1; round <= maxRound; round++) {
                roundSelect.append(new Option(TX.runde + ' ' + round, String(round), false, round === Number(state.round)));
            }
        }

        function renderActive() {
            const answerWasOpen = activeBox.querySelector('details')?.open || false;
            activeBox.replaceChildren();
            const active = state.active;
            activeBox.hidden = !active;
            if (!active) return;
            activeBox.append(node('h2', '', TX.aktive_frage + ' · ' + active.category + ' · ' + active.points + ' ' + TX.punkte));
            activeBox.append(node('p', '', active.question || ''));
            if (active.image_url) {
                const image = node('img');
                image.src = active.image_url;
                image.alt = '';
                image.style.maxWidth = '100%';
                activeBox.append(image);
            }
            if (active.answer) {
                const answer = document.createElement('details');
                const summary = node('summary', '', TX.antwort);
                answer.append(summary, node('p', 'answer', active.answer));
                answer.open = answerWasOpen;
                activeBox.append(answer);
            }
            const actions = node('div', 'actions');
            if (!active.revealed) {
                const reveal = node('button', 'control-button primary', TX.frage_anzeigen);
                reveal.type = 'button';
                reveal.addEventListener('click', () => send('reveal'));
                actions.append(reveal);
            } else {
                actions.append(node('strong', '', TX.frage_angezeigt));
                const timer = node('button', 'control-button', TX.timer_starten);
                timer.type = 'button';
                timer.disabled = !!active.timer_started_at && !active.timerPaused;
                timer.addEventListener('click', () => send(active.timerPaused ? 'timer_resume' : 'start_timer'));
                actions.append(timer);
                const buzzer = node('button', 'control-button', TX.buzzer_freigeben);
                buzzer.type = 'button';
                buzzer.disabled = !!active.buzzOpen;
                buzzer.addEventListener('click', () => send('buzz_open'));
                actions.append(buzzer);
                for (const [mode, label] of [['right', TX.richtig], ['wrong', TX.falsch], ['none', TX.ohne_punkte]]) {
                    const resolve = node('button', 'control-button', label);
                    resolve.type = 'button';
                    resolve.addEventListener('click', () => send('resolve', { mode, steal_mode: 'none' }));
                    actions.append(resolve);
                }
            }
            const cancel = node('button', 'control-button danger', TX.frage_abbrechen);
            cancel.type = 'button';
            cancel.addEventListener('click', () => send('cancel_question'));
            actions.append(cancel);
            activeBox.append(actions);
        }

        function renderGrid() {
            const openSections = new Set(Array.from(grid.querySelectorAll('details[open]'), item => item.dataset.section));
            grid.replaceChildren();
            const board = state.board || [];
            const played = new Set((state.played || []).map(field => Number(field.slot) + ':' + Number(field.points)));
            const points = pointsByRound[Number(state.round)] || pointsByRound[1];
            for (let slot = 0; slot < 6; slot++) {
                const entry = board.find(item => Number(item.slot) === slot) || null;
                const card = node('section', 'category');
                const heading = node('h2', '', entry ? entry.name : (TX.kategorie_zuweisen));
                card.append(heading);
                const category = document.createElement('select');
                category.setAttribute('aria-label', TX.kategorie_zuweisen);
                category.append(new Option(TX.kategorie_zuweisen, ''));
                for (const item of state.categories || []) {
                    category.append(new Option(item.name, String(item.id), false, entry && Number(entry.category_id) === Number(item.id)));
                }
                category.disabled = !!state.active;
                category.addEventListener('change', async () => {
                    if (!category.value) return;
                    const ok = await send('set_slot', { slot, category_id: category.value, keep_points: '1' });
                    if (!ok) await refresh();
                });
                card.append(category);
                if (!entry) {
                    card.append(node('p', 'empty', TX.kategorie_fehlt));
                } else {
                    for (const value of points) {
                        const questions = questionPool.filter(q => Number(q.slot) === slot && Number(q.points) === value);
                        const section = document.createElement('details');
                        section.className = 'points';
                        section.dataset.section = slot + ':' + value;
                        section.open = openSections.has(section.dataset.section);
                        const summary = node('summary', '', value + ' ' + TX.punkte + ' · ' + questions.length + ' ' + TX.fragen);
                        section.append(summary);
                        const list = node('div', 'question-list');
                        if (!questions.length) {
                            list.append(node('span', 'empty', TX.keine_frage));
                        }
                        for (const question of questions) {
                            const button = node('button', 'question-choice', question.question);
                            button.type = 'button';
                            button.disabled = !!state.active || played.has(slot + ':' + value);
                            button.addEventListener('click', () => send('open_question_by_id', {
                                slot,
                                question_id: question.id
                            }));
                            list.append(button);
                        }
                        section.append(list);
                        card.append(section);
                    }
                }
                grid.append(card);
            }
        }

        async function refresh() {
            try {
                const response = await fetch(apiUrl, { cache: 'no-store' });
                if (!response.ok) throw new Error('status');
                state = await response.json();
                await refreshPool();
                renderRound();
                renderActive();
                renderGrid();
                if (!state.active) status.textContent = '';
            } catch (e) {
                status.textContent = TX.fehler;
            }
        }

        roundSelect.addEventListener('change', () => send('set_round', { round: roundSelect.value }));
        async function poll() {
            try {
                const modeResponse = await fetch('/api/room_mode.php?code=' + encodeURIComponent(code), { cache: 'no-store' });
                if (!modeResponse.ok) throw new Error('room_mode');
                const modeData = await modeResponse.json();
                if (modeData.mode && !['points', 'schnellmodus'].includes(modeData.mode)) {
                    location.href = '/modes/host_control.php?code=' + encodeURIComponent(code);
                    return;
                }
            } catch (e) {
                status.textContent = TX.fehler;
            }
            await refresh();
            setTimeout(poll, 2000);
        }
        poll();
    })();
    </script>
    <?php else: ?>
    <iframe src="<?= htmlspecialchars($controlUrl, ENT_QUOTES) ?>" title="Spielsteuerung"></iframe>
    <?php endif; ?>
</body>
</html>
