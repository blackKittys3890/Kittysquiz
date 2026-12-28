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
$isLms = $room['mode'] === 'last_man_standing';
$pageTitle = $isLms
    ? 'Last Man Standing · Host-Control · ' . $code
    : t($isBoard ? 'hm.fragensteuerung' : 'hm.steuerung_titel', ['code' => $code]);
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
        body.lms-control-page { background: #101114; color: #f5f2e9; }
        .lms-control-page header { background: #18191c; border-bottom: 1px solid #393a3b; }
        .lms-control-page header h1 { letter-spacing: .02em; }
        .lms-control-page header .mode-switch-box.host-control-mode button.mode-open { background: #d58b23; color: #17120a; }
        .lms-control-page .lms-host-shell { display: grid; grid-template-columns: minmax(270px, 360px) minmax(0, 1fr); gap: 18px; max-width: 1500px; margin: 0 auto; padding: 20px; }
        .lms-control-page .lms-rail, .lms-control-page .lms-console { min-width: 0; border: 1px solid #393a3b; border-radius: 16px; background: #191a1d; }
        .lms-control-page .lms-rail { padding: 18px; }
        .lms-control-page .lms-console { padding: 22px; background: #202124; }
        .lms-control-page .lms-eyebrow { color: #e4a344; font-size: 11px; font-weight: 900; letter-spacing: .18em; text-transform: uppercase; }
        .lms-control-page .lms-rail h2, .lms-control-page .lms-console h2 { margin: 6px 0 14px; }
        .lms-control-page .lms-state { padding: 12px; border-left: 3px solid #e4a344; background: #242528; color: #e6e2d9; }
        .lms-control-page .lms-current { margin: 14px 0; padding: 16px; border: 1px solid #70501f; border-radius: 12px; background: linear-gradient(135deg, #332514, #24201a); }
        .lms-control-page .lms-current-name { margin-top: 5px; font-size: 1.35rem; font-weight: 900; }
        .lms-control-page .lms-participants { display: grid; gap: 8px; margin-top: 14px; }
        .lms-control-page .lms-participant { display: flex; justify-content: space-between; gap: 10px; padding: 10px; border: 1px solid #38393a; border-radius: 9px; background: #202124; }
        .lms-control-page .lms-participant small { display: block; color: #b6b2aa; margin-top: 3px; }
        .lms-control-page .lms-config { display: grid; gap: 11px; margin-top: 14px; }
        .lms-control-page .lms-config label { display: grid; gap: 5px; color: #d0ccc3; font-size: 13px; font-weight: 750; }
        .lms-control-page .lms-config input, .lms-control-page .lms-config select, .lms-control-page .lms-search, .lms-control-page .lms-wrong input {
            width: 100%; padding: 11px 12px; border: 1px solid #55565a; border-radius: 9px; background: #141518; color: #fff; font: inherit;
        }
        .lms-control-page .lms-btn { border: 0; border-radius: 9px; padding: 11px 14px; background: #d58b23; color: #17120a; font: inherit; font-weight: 900; cursor: pointer; }
        .lms-control-page .lms-btn:hover { filter: brightness(1.1); }
        .lms-control-page .lms-btn:disabled { opacity: .45; cursor: not-allowed; }
        .lms-control-page .lms-btn.secondary { border: 1px solid #56575a; background: #303134; color: #f5f2e9; }
        .lms-control-page .lms-btn.danger { background: #9e3540; color: white; }
        .lms-control-page .lms-setup-actions, .lms-control-page .lms-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .lms-control-page .lms-setup-actions a { display: inline-flex; align-items: center; text-decoration: none; }
        .lms-control-page .lms-assignment { display: grid; gap: 8px; margin-top: 10px; }
        .lms-control-page .lms-assignment-row { display: grid; grid-template-columns: minmax(0, 1fr) 120px; gap: 8px; align-items: center; }
        .lms-control-page .lms-assignment-row select { min-width: 0; padding: 7px; border: 1px solid #55565a; border-radius: 7px; background: #141518; color: #fff; }
        .lms-control-page .lms-console-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
        .lms-control-page .lms-turn-meta { color: #c4c0b7; }
        .lms-control-page .lms-turn-meta strong { color: #f2b34e; }
        .lms-control-page .lms-audio-share { display: grid; gap: 8px; margin-bottom: 20px; padding: 14px; border: 1px solid #45464a; border-radius: 12px; background: #191a1d; }
        .lms-control-page .lms-audio-share-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .lms-control-page .lms-audio-share select { flex: 1 1 220px; min-width: 0; padding: 11px 12px; border: 1px solid #55565a; border-radius: 9px; background: #141518; color: #fff; }
        .lms-control-page .lms-audio-share .lms-btn.is-on { background: #15803d; color: #fff; }
        .lms-control-page .lms-audio-share-status { min-height: 1.5em; color: #f2b34e; }
        .lms-control-page .lms-audio-level { display: grid; grid-template-columns: minmax(100px, 1fr) minmax(150px, auto); align-items: center; gap: 8px; color: #c4c0b7; font-size: 12px; }
        .lms-control-page .lms-audio-meter { height: 10px; overflow: hidden; border-radius: 999px; background: #303134; }
        .lms-control-page .lms-audio-meter-fill { display: block; width: 0; height: 100%; background: #777; transition: width 100ms linear, background-color 100ms linear; }
        .lms-control-page .lms-audio-level.has-signal .lms-audio-meter-fill { background: #34d399; }
        .lms-control-page .lms-audio-level.too-loud .lms-audio-meter-fill { background: #ef4444; }
        .lms-control-page .lms-picker { margin-top: 20px; }
        .lms-control-page .lms-results { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 10px; margin-top: 12px; }
        .lms-control-page .lms-solution { display: grid; grid-template-rows: 100px auto; overflow: hidden; padding: 0; border: 1px solid #45464a; border-radius: 10px; background: #17181a; color: #fff; text-align: left; cursor: pointer; }
        .lms-control-page .lms-solution:hover, .lms-control-page .lms-solution.selected { border-color: #e4a344; box-shadow: 0 0 0 1px #e4a344; }
        .lms-control-page .lms-solution img { width: 100%; height: 100px; object-fit: cover; background: #2a2b2d; }
        .lms-control-page .lms-solution span { padding: 9px; font-weight: 800; overflow-wrap: anywhere; }
        .lms-control-page .lms-preview { display: grid; grid-template-columns: minmax(140px, 260px) minmax(0, 1fr); gap: 16px; align-items: center; margin-top: 16px; padding: 14px; border: 1px solid #70501f; border-radius: 12px; background: #2b241b; }
        .lms-control-page .lms-preview[hidden] { display: none; }
        .lms-control-page .lms-preview img { width: 100%; max-height: 190px; object-fit: contain; border-radius: 8px; background: #111; }
        .lms-control-page .lms-preview h3 { margin: 0 0 12px; }
        .lms-control-page .lms-wrong { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; align-items: end; margin-top: 22px; padding-top: 18px; border-top: 1px solid #414246; }
        .lms-control-page .lms-wrong label { display: grid; gap: 6px; color: #d0ccc3; font-weight: 750; }
        .lms-control-page .lms-notice { min-height: 1.5em; margin-top: 12px; color: #f2b34e; }
        .lms-control-page .lms-display-note { color: #c4c0b7; font-size: 12px; }
        @media (max-width: 600px) {
            header { padding: 10px; }
            header h1 { font-size: 15px; }
            header a { padding: 7px 8px; font-size: 13px; }
            .mode-switch-box.host-control-mode > span { display: none; }
            .mode-switch-box.host-control-mode button.mode-open { padding: 7px 8px; font-size: 13px; }
            .board-control { padding: 12px; }
        }
        @media (max-width: 850px) {
            .lms-control-page .lms-host-shell { grid-template-columns: 1fr; padding: 12px; }
            .lms-control-page .lms-preview { grid-template-columns: 1fr; }
            .lms-control-page .lms-wrong { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body class="<?= $isLms ? 'lms-control-page' : '' ?>">
    <?php if ($isLms): ?>
    <script>
    window.KRHostAudioShareConfig = {
        code: <?= json_encode($code) ?>,
        isHost: true,
        usePageRoom: false
    };
    </script>
    <script src="/js/host-audio-share.js?v=2" defer></script>
    <?php endif; ?>
    <header>
        <h1><?= htmlspecialchars($pageTitle) ?></h1>
        <?php require dirname(__DIR__) . '/modus_auswahl.php'; ?>
        <?php if ($isLms): ?>
            <span class="lms-display-note">Spielfeld &amp; Host-Kamera bleiben im Spiel-Tab</span>
        <?php else: ?>
            <a href="<?= htmlspecialchars($displayUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener"><?= t('hm.spielfeld_oeffnen') ?></a>
        <?php endif; ?>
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
    <?php elseif ($isLms): ?>
    <main class="lms-host-shell">
        <aside class="lms-rail">
            <div class="lms-eyebrow">Last Man Standing · Host Console</div>
            <h2>Runde &amp; Teams</h2>
            <div id="lmsControlState" class="lms-state" role="status">Spielstatus wird geladen …</div>
            <div id="lmsSetupPanel"></div>
            <div class="lms-eyebrow" style="margin-top:22px">Teilnehmende</div>
            <div id="lmsParticipants" class="lms-participants"></div>
            <p class="lms-display-note">Das Spielfeld und die Host-Kamera bleiben im ursprünglichen Spiel-Tab aktiv.</p>
        </aside>
        <section class="lms-console">
            <section class="lms-audio-share">
                <div>
                    <div class="lms-eyebrow">Ton an Mitspieler teilen</div>
                    <div class="lms-display-note">Tab-/Systemton oder einen Audioeingang auswählen. Beim Tab-Teilen im Browserdialog „Ton teilen“ aktivieren.</div>
                </div>
                <div class="lms-audio-share-row">
                    <select id="hmAudioSource" aria-label="Audioquelle">
                        <option value="">Tab-/Systemton (beim Start auswählen)</option>
                    </select>
                    <button id="hmAudioBtn" class="lms-btn secondary" type="button" disabled>🔊 Ton für alle teilen</button>
                </div>
                <div id="hmAudioStatus" class="lms-audio-share-status" role="status" aria-live="polite"></div>
                <div class="lms-audio-level" id="hmAudioLevel" role="meter" aria-label="Audiopegel" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-valuetext="Pegel wird während der Tonfreigabe angezeigt">
                    <span class="lms-audio-meter" aria-hidden="true"><span class="lms-audio-meter-fill" id="hmAudioLevelFill"></span></span>
                    <span id="hmAudioLevelText">Pegel erscheint während der Tonfreigabe.</span>
                </div>
            </section>
            <div class="lms-console-top">
                <div>
                    <div class="lms-eyebrow">Zugsteuerung</div>
                    <h2 id="lmsTurnTitle">Warte auf den Spielstatus</h2>
                    <div id="lmsTurnMeta" class="lms-turn-meta"></div>
                </div>
                <div>
                    <div id="lmsCategory" class="lms-eyebrow"></div>
                    <button id="lmsResetRound" class="lms-btn secondary" type="button" hidden>Runde zurücksetzen</button>
                </div>
            </div>
            <section id="lmsPicker" class="lms-picker" hidden>
                <label class="lms-eyebrow" for="lmsSolutionSearch">Lösung suchen</label>
                <input id="lmsSolutionSearch" class="lms-search" type="search" autocomplete="off" placeholder="Begriff oder Alias eingeben …">
                <div id="lmsSolutionResults" class="lms-results" aria-live="polite"></div>
                <div id="lmsSolutionPreview" class="lms-preview" hidden>
                    <img id="lmsPreviewImage" alt="">
                    <div><h3 id="lmsPreviewTitle"></h3><button id="lmsConfirmSolution" class="lms-btn" type="button">Als richtige Lösung bestätigen</button></div>
                </div>
                <div class="lms-wrong">
                    <label for="lmsWrongAnswer">Kein Treffer? Gesagte Antwort eintragen
                        <input id="lmsWrongAnswer" type="text" maxlength="200" placeholder="Antwort des Teams">
                    </label>
                    <button id="lmsMarkWrong" class="lms-btn danger" type="button">Falsch · −1 Herz</button>
                </div>
            </section>
            <div id="lmsControlNotice" class="lms-notice" role="status"></div>
        </section>
    </main>
    <script>
    (() => {
        const code = <?= json_encode($code) ?>;
        const apiUrl = '/modes/last_man_standing/lms_api.php';
        const stateBox = document.getElementById('lmsControlState');
        const setupPanel = document.getElementById('lmsSetupPanel');
        const participantsBox = document.getElementById('lmsParticipants');
        const turnTitle = document.getElementById('lmsTurnTitle');
        const turnMeta = document.getElementById('lmsTurnMeta');
        const categoryBox = document.getElementById('lmsCategory');
        const resetRound = document.getElementById('lmsResetRound');
        const picker = document.getElementById('lmsPicker');
        const search = document.getElementById('lmsSolutionSearch');
        const results = document.getElementById('lmsSolutionResults');
        const preview = document.getElementById('lmsSolutionPreview');
        const previewImage = document.getElementById('lmsPreviewImage');
        const previewTitle = document.getElementById('lmsPreviewTitle');
        const confirmSolution = document.getElementById('lmsConfirmSolution');
        const wrongAnswer = document.getElementById('lmsWrongAnswer');
        const markWrong = document.getElementById('lmsMarkWrong');
        const notice = document.getElementById('lmsControlNotice');
        let state = null;
        let selectedSolutionId = null;
        let turnSignature = '';
        let setupSignature = '';
        let setupScope = 'team';
        let setupHearts = '2';
        let setupCategory = '';
        let busy = false;

        const el = (tag, cls, text) => {
            const node = document.createElement(tag);
            if (cls) node.className = cls;
            if (text !== undefined) node.textContent = text;
            return node;
        };
        const currentEntity = () => (state && state.entities || []).find(item => String(item.id) === String(state.current_entity_id));
        const currentTurnSignature = () => state && state.phase === 'playing'
            ? String(state.turn_no) + ':' + String(state.current_entity_id)
            : '';

        function errorMessage(code) {
            const messages = {
                category: 'Bitte eine gültige Kategorie auswählen.',
                no_terms: 'Diese Kategorie enthält noch keine Lösungen.',
                settings: 'Bitte gültige Einstellungen für die Herzen festlegen.',
                teams: 'Mindestens zwei Teams brauchen aktive Mitglieder.',
                players: 'Mindestens zwei aktive Spieler werden benötigt.',
                solution: 'Die ausgewählte Lösung konnte nicht bestätigt werden.',
                term_used: 'Diese Lösung wurde bereits aufgedeckt.',
                stale_turn: 'Der Zug hat inzwischen gewechselt. Der Status wurde aktualisiert.',
                no_turn: 'Aktuell ist kein Zug offen.',
                running: 'Die Runde läuft bereits.',
                team: 'Bitte ein gültiges Team auswählen.',
                player: 'Der Spieler ist nicht mehr in diesem Raum.',
                host_only: 'Nur der Host kann diese Aktion ausführen.'
            };
            return messages[code] || ('Aktion fehlgeschlagen: ' + code);
        }

        async function post(action, values, endpoint) {
            const body = new URLSearchParams(Object.assign({ code, action }, values || {}));
            const response = await fetch(endpoint || apiUrl, { method: 'POST', body, cache: 'no-store', credentials: 'same-origin' });
            const result = await response.json();
            if (!response.ok || result.ok === false) throw new Error(result.error || 'request');
            return result;
        }

        async function run(action) {
            if (busy) return;
            busy = true;
            notice.textContent = '';
            try {
                await action();
                await refresh();
            } catch (error) {
                notice.textContent = errorMessage(error.message || 'request');
                if (error.message === 'stale_turn' || error.message === 'term_used') await refresh();
            } finally {
                busy = false;
                updateActionButtons();
            }
        }

        function renderSetup() {
            const signature = JSON.stringify({
                phase: state.phase,
                categories: state.categories || [],
                players: (state.players || []).map(p => [p.id, p.name, p.team_id, p.is_host]),
                teams: (state.teams || []).map(t => [t.id, t.name, t.color]),
                entities: (state.entities || []).map(item => [item.id, item.name, item.hearts, item.total_points])
            });
            if (signature === setupSignature) return;
            setupSignature = signature;
            setupPanel.replaceChildren();
            participantsBox.replaceChildren();
            const editing = state.phase === 'idle';
            const activeEntities = state.entities || [];
            for (const entity of activeEntities) {
                const row = el('div', 'lms-participant');
                const name = el('div', '', entity.name);
                const stats = el('strong', '', state.phase === 'playing'
                    ? '♥ ' + entity.hearts + ' · ' + entity.total_points + ' P'
                    : entity.total_points + ' P');
                row.append(name, stats);
                participantsBox.append(row);
            }
            if (editing) {
                const title = el('div', 'lms-eyebrow', 'Runde konfigurieren');
                const form = el('div', 'lms-config');
                const scopeLabel = el('label', '', 'Wertung für');
                const scope = document.createElement('select');
                scope.append(new Option('Teams', 'team'), new Option('Spieler einzeln', 'player'));
                scope.value = setupScope;
                scope.addEventListener('change', () => { setupScope = scope.value; });
                scopeLabel.append(scope);
                const heartsLabel = el('label', '', 'Herzen pro Team / Spieler');
                const hearts = document.createElement('input');
                hearts.type = 'number';
                hearts.min = '1';
                hearts.max = '100';
                hearts.value = setupHearts;
                hearts.addEventListener('input', () => { setupHearts = hearts.value; });
                heartsLabel.append(hearts);
                const categoryLabel = el('label', '', 'Kategorie');
                const category = document.createElement('select');
                category.append(new Option('Kategorie auswählen …', ''));
                for (const item of state.categories || []) {
                    const option = new Option(item.name + ' (' + item.terms + ' Begriffe)', String(item.id));
                    option.disabled = Number(item.terms) < 1;
                    category.append(option);
                }
                category.value = setupCategory;
                category.addEventListener('change', () => { setupCategory = category.value; });
                categoryLabel.append(category);
                form.append(scopeLabel, heartsLabel, categoryLabel);
                setupPanel.append(title, form);

                const actions = el('div', 'lms-setup-actions');
                const start = el('button', 'lms-btn', 'Runde starten');
                start.type = 'button';
                start.addEventListener('click', () => {
                    if (!setupCategory) {
                        notice.textContent = 'Bitte zuerst eine Kategorie wählen.';
                        return;
                    }
                    run(() => post('start', {
                        category_id: setupCategory,
                        scope: setupScope,
                        hearts_per_entity: setupHearts
                    }));
                });
                const manage = el('a', 'lms-btn secondary', 'Bilder & Lösungen verwalten');
                manage.href = '/shared/fragen/fragen.php?modus=last_man_standing';
                const reset = el('button', 'lms-btn secondary', 'Punkte zurücksetzen');
                reset.type = 'button';
                reset.addEventListener('click', () => {
                    if (window.confirm('Alle Last-Man-Standing-Gesamtpunkte dieses Raums zurücksetzen?')) run(() => post('reset_scores'));
                });
                actions.append(start, manage, reset);
                setupPanel.append(actions);
            } else if (state.phase === 'finished') {
                const actions = el('div', 'lms-setup-actions');
                const next = el('button', 'lms-btn', 'Nächste Runde vorbereiten');
                next.type = 'button';
                next.addEventListener('click', () => run(() => post('reset')));
                const reset = el('button', 'lms-btn secondary', 'Punkte zurücksetzen');
                reset.type = 'button';
                reset.addEventListener('click', () => {
                    if (window.confirm('Alle Last-Man-Standing-Gesamtpunkte dieses Raums zurücksetzen?')) run(() => post('reset_scores'));
                });
                actions.append(next, reset);
                setupPanel.append(actions);
            }

            if (state.phase === 'playing') {
                setupPanel.append(el('div', 'lms-display-note', 'Teams können während einer laufenden Runde nicht geändert werden. Nach Rundenende kannst du sie für die nächste Runde anpassen.'));
            } else {
                const assignmentsHeading = el('div', 'lms-eyebrow', 'Teamzuordnung');
                const assignments = el('div', 'lms-assignment');
                const players = (state.players || []).filter(player => !player.is_host);
                if (!players.length) assignments.append(el('div', 'lms-display-note', 'Warte auf Teilnehmende im Spiel-Tab.'));
                for (const player of players) {
                    const row = el('div', 'lms-assignment-row');
                    row.append(el('span', '', player.name));
                    const team = document.createElement('select');
                    team.setAttribute('aria-label', 'Team für ' + player.name);
                    team.append(new Option('Kein Team', '0'));
                    for (const item of state.teams || []) team.append(new Option(item.name, String(item.team_id)));
                    team.value = player.team_id === null ? '0' : String(player.team_id);
                    team.addEventListener('change', () => run(async () => {
                        await post('assign_team', { discord_id: player.id, team_id: team.value });
                        notice.textContent = 'Teamzuordnung gespeichert.';
                    }));
                    row.append(team);
                    assignments.append(row);
                }
                setupPanel.append(assignmentsHeading, assignments);
            }
        }

        function renderTurn() {
            const current = currentEntity();
            const signature = currentTurnSignature();
            if (signature !== turnSignature) {
                turnSignature = signature;
                selectedSolutionId = null;
                search.value = '';
                wrongAnswer.value = '';
                notice.textContent = '';
            }
            picker.hidden = state.phase !== 'playing';
            categoryBox.textContent = state.category ? 'Kategorie · ' + state.category : '';
            if (state.phase === 'playing') {
                turnTitle.textContent = 'Dran: ' + (current ? current.name : '–');
                turnMeta.innerHTML = '<strong>Zug ' + state.turn_no + '</strong> · ' +
                    (current ? '♥ ' + current.hearts + ' · ' + current.total_points + ' Gesamtpunkte' : 'Teilnehmer wird geladen');
            } else if (state.phase === 'finished') {
                turnTitle.textContent = state.winner ? 'Runde beendet · ' + state.winner : 'Runde beendet';
                turnMeta.textContent = state.last ? 'Letzte Antwort: ' + state.last.answer : 'Ergebnis im Spielfeld anzeigen.';
            } else {
                turnTitle.textContent = 'Warte auf den Start';
                turnMeta.textContent = 'Einstellungen, Herzen und Kategorie links festlegen.';
            }
            resetRound.hidden = state.phase !== 'playing';
            renderSolutions();
            updateActionButtons();
        }

        function renderSolutions() {
            results.replaceChildren();
            const term = search.value.trim().toLocaleLowerCase();
            if (!state || state.phase !== 'playing') {
                preview.hidden = true;
                return;
            }
            if (!term) {
                results.append(el('div', 'lms-display-note', 'Tippe einen Begriff oder Alias ein, um offene Lösungen zu durchsuchen.'));
                preview.hidden = true;
                return;
            }
            const matches = (state.solutions || []).filter(solution => {
                if (solution.revealed) return false;
                const text = [solution.question].concat(solution.aliases || []).join(' ').toLocaleLowerCase();
                return text.includes(term);
            }).slice(0, 30);
            if (!matches.length) results.append(el('div', 'lms-display-note', 'Keine offene Lösung passt. Du kannst die gesagte Antwort unten als falsch markieren.'));
            for (const solution of matches) {
                const button = el('button', 'lms-solution' + (String(solution.id) === String(selectedSolutionId) ? ' selected' : ''));
                button.type = 'button';
                if (solution.image_url) {
                    const image = document.createElement('img');
                    image.src = solution.image_url;
                    image.alt = '';
                    button.append(image);
                } else {
                    const placeholder = el('div', '', 'Kein Bild');
                    placeholder.style.cssText = 'display:grid;place-items:center;background:#2a2b2d;color:#aaa';
                    button.append(placeholder);
                }
                button.append(el('span', '', solution.question));
                button.addEventListener('click', () => {
                    selectedSolutionId = solution.id;
                    previewTitle.textContent = solution.question;
                    previewImage.src = solution.image_url || '';
                    previewImage.alt = solution.question;
                    previewImage.hidden = !solution.image_url;
                    preview.hidden = false;
                    renderSolutions();
                    updateActionButtons();
                });
                results.append(button);
            }
            const selected = (state.solutions || []).find(solution => String(solution.id) === String(selectedSolutionId) && !solution.revealed);
            if (selected) {
                previewTitle.textContent = selected.question;
                previewImage.src = selected.image_url || '';
                previewImage.alt = selected.question;
                previewImage.hidden = !selected.image_url;
                preview.hidden = false;
            } else {
                preview.hidden = true;
                selectedSolutionId = null;
            }
        }

        function updateActionButtons() {
            const active = !!state && state.phase === 'playing' && !busy;
            confirmSolution.disabled = !active || selectedSolutionId === null;
            markWrong.disabled = !active || !wrongAnswer.value.trim();
            resetRound.disabled = busy;
        }

        async function refresh() {
            try {
                const response = await fetch(apiUrl + '?code=' + encodeURIComponent(code) + '&action=state', {
                    cache: 'no-store', credentials: 'same-origin'
                });
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.error || 'state');
                state = result;
                stateBox.textContent = state.phase === 'playing'
                    ? 'Runde läuft · Zug ' + state.turn_no
                    : state.phase === 'finished' ? 'Runde abgeschlossen' : 'Bereit für eine neue Runde';
                renderSetup();
                renderTurn();
            } catch (error) {
                stateBox.textContent = 'Verbindung zum Spiel fehlgeschlagen.';
                notice.textContent = errorMessage(error.message || 'state');
            }
        }

        search.addEventListener('input', renderSolutions);
        wrongAnswer.addEventListener('input', updateActionButtons);
        confirmSolution.addEventListener('click', () => {
            const selected = (state && state.solutions || []).find(solution => String(solution.id) === String(selectedSolutionId));
            if (!selected) return;
            run(() => post('mark', {
                answer: selected.question,
                item_id: String(selected.id),
                correct: '1',
                turn_no: String(state.turn_no),
                entity_id: String(state.current_entity_id)
            }));
        });
        markWrong.addEventListener('click', () => run(() => post('mark', {
            answer: wrongAnswer.value.trim(),
            correct: '0',
            turn_no: String(state.turn_no),
            entity_id: String(state.current_entity_id)
        })));
        resetRound.addEventListener('click', () => {
            if (window.confirm('Die laufende Runde wirklich zurücksetzen?')) run(() => post('reset'));
        });
        refresh();
        setInterval(refresh, 2000);
    })();
    </script>
    <?php else: ?>
    <iframe src="<?= htmlspecialchars($controlUrl, ENT_QUOTES) ?>" title="Spielsteuerung"></iframe>
    <?php endif; ?>
</body>
</html>
