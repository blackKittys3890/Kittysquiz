// Version 1.1 – Quiz-Duell Client (aus modes/quiz/quiz.php ausgelagert)
const GAST_HINWEIS = '🎓 Du spielst als Gast. Deine Ergebnisse werden nicht gespeichert. Melde dich an, damit deine Statistik zählt.';
const URL_ROOM = '/modes/quiz/quiz.php?code=' + encodeURIComponent(CODE);
const COLORS = ['#e74c3c', '#3498db', '#f1c40f', '#2ecc71'];
const LETTERS = ['A', 'B', 'C', 'D'];
// Formen zusätzlich zu den Farben (für Farbenblinde)
const SYMBOLS = ['▲', '●', '■', '★'];
const root = document.getElementById('root');
const flashEl = document.getElementById('flash');
let st = null, recvAt = 0, busy = false, buzzOn = false;
let hideCode = false;
let showQr = false;
try { showQr = localStorage.getItem('kr_show_qr') === '1'; } catch (e) {}
try { hideCode = localStorage.getItem('kr_hide_code') === '1'; } catch (e) {}

function esc(s) { const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML; }
function flash(t) { flashEl.textContent = t || ''; }
function remainingNow() { return Math.max(0, (st.remaining_ms || 0) - (Date.now() - recvAt)); }

async function post(params) {
    const r = await fetch(URL_ROOM, { method: 'POST', body: new URLSearchParams(params) });
    return r.json();
}

async function poll() {
    try {
        const r = await fetch(URL_ROOM + '&api=state', { cache: 'no-store' });
        const j = await r.json();
        if (j.ok) {
            st = j; recvAt = Date.now();
            render();
            if (IS_HOST) hostTick();
            kiQuizTick();
            devQuizTick();
        }
    } catch (e) { /* Netz kurz weg, nächster Versuch folgt */ }
    setTimeout(poll, 1000);
}

async function advance(force) {
    if (busy) return;
    busy = true;
    try {
        const j = await post({ act: 'advance', force: force ? '1' : '' });
        if (!j.ok && force) flash(j.error || '');
    } finally { busy = false; }
}

// Die Lehrkraft-Seite schaltet automatisch weiter: nach Zeitablauf oder wenn alle geantwortet haben, und nach der Auflösung
function hostTick() {
    if (!st || busy) return;
    if (st.phase === 'question') {
        const left = remainingNow();
        if (left <= 0 || (st.active > 0 && st.answered >= st.active)) advance(false);
    } else if (st.phase === 'reveal') {
        const serverNow = st.now + (Date.now() - recvAt);
        if (serverNow - st.phase_ms >= 6000) advance(false);
    }
}

function list(arr, withScore) {
    return '<ul style="list-style:none;padding:0">' + arr.map(r =>
        `<li>${esc(r.name)}${withScore ? ' – ' + r.score : ''}</li>`).join('') + '</ul>';
}

// QR-Code für den Beitritt (lokal erzeugt, keine externe Seite)
function qrSvg(text) {
    const q = qrcode(0, 'M');
    q.addData(text);
    q.make();
    return q.createSvgTag(4, 2, 'QR-Code zum Beitritt');
}

function renderLobby() {
    let h = '<div class="card"><h2>Warten auf den Start</h2>';
    if (IS_GUEST) h += `<p class="small"><strong>${esc(GAST_HINWEIS)}</strong></p>`;
    if (IS_HOST) {
        const codeAnzeige = hideCode ? '<span class="code">•••••</span> <span class="small">(verborgen, Streamer-Modus)</span>' : `<span class="code">${esc(CODE)}</span>`;
        h += `<p>Raum-Code: ${codeAnzeige}
              <label class="small"><input type="checkbox" id="hideCodeOn" ${hideCode ? 'checked' : ''}> Raum-Code verbergen (Streamer)</label></p>
              <p><button class="btn" data-qr-toggle="1">${showQr ? 'QR-Code ausblenden' : 'QR-Code anzeigen'}</button></p>
              ${showQr ? `<div class="qr-beitritt" style="max-width:220px;background:#fff;padding:8px;border-radius:8px;">${qrSvg(JOIN_LINK)}</div>
              <p class="small">Scanne den QR-Code oder öffne den Link.</p>` : ''}
              <p><label><input type="checkbox" id="buzzOn" ${buzzOn ? 'checked' : ''}> Buzzer-Modus (nur ein Team antwortet)</label></p>
              <p class="small">Link für Schüler und Gäste:<br>${esc(JOIN_LINK)}</p>
              <p class="small">Zuschauer-Link (sieht alles, wird nicht gezählt):<br>${esc(JOIN_LINK + '&zuschauer=1')}</p>
              <button class="btn" data-act="start">Quiz starten</button>
              <p class="small">Teilnehmer: ${(st.ranking || []).length}</p>${list(st.ranking || [], false)}`;
    } else {
        h += '<p>Das Quiz startet gleich. Bleib auf dieser Seite.</p>';
    }
    return h + '</div>';
}

function emojiBar() {
    return '<div class="emoji-bar">' + ['👍', '😂', '🔥', '👏', '😮'].map(e =>
        `<button class="btn btn-ghost" data-emoji="${e}">${e}</button>`).join('') + '</div>';
}

// Bild-Enthüllung: Kacheln werden in einer festen, für alle gleichen Reihenfolge nach und nach entfernt
const REVEAL_COLS = 8, REVEAL_ROWS = 5;
function revealOrder(seed) {
    const n = REVEAL_COLS * REVEAL_ROWS;
    const idx = [...Array(n).keys()];
    const key = i => Math.imul(i + 1, 2654435761) ^ Math.imul(seed + 7, 40503) ^ (i * 97);
    return idx.sort((a, b) => (key(a) >>> 0) - (key(b) >>> 0));
}
function revealImageHtml(q, fraction) {
    const order = revealOrder(st.qno || 0);
    const hiddenCount = Math.round((1 - fraction) * order.length);
    const hiddenSet = new Set(order.slice(0, hiddenCount));
    let tiles = '';
    if (hiddenCount > 0) {
        for (let i = 0; i < REVEAL_COLS * REVEAL_ROWS; i++) {
            if (!hiddenSet.has(i)) continue;
            const c = i % REVEAL_COLS, r = Math.floor(i / REVEAL_COLS);
            tiles += `<div style="position:absolute;left:${c * 100 / REVEAL_COLS}%;top:${r * 100 / REVEAL_ROWS}%;width:${100 / REVEAL_COLS}%;height:${100 / REVEAL_ROWS}%;background:#1b1b2f"></div>`;
        }
    }
    return `<div style="position:relative;margin:12px 0;border-radius:12px;overflow:hidden;background:#111">
              <img src="${esc(q.image)}" alt="" style="display:block;width:100%;max-height:340px;object-fit:contain" referrerpolicy="no-referrer">
              ${tiles}
            </div>`;
}

function renderQuestion() {
    const q = st.question;
    const left = Math.ceil(remainingNow() / 1000);
    let h = `<div class="card"><div class="timer">${left} s</div><h2>${esc(q.text)}</h2>`;
    if (q.image) h += revealImageHtml(q, Math.max(0, Math.min(1, 1 - remainingNow() / (q.seconds * 1000))));
    if (IS_HOST) {
        h += `<p>${st.answered} von ${st.active} haben geantwortet</p>${st.buzz ? '<p>Gebuzzert: ' + esc(st.buzz.name) + '</p>' : ''}
              <div class="opts">${q.options.map((o, i) =>
                `<div class="opt" style="background:${COLORS[i]}">${LETTERS[i]}: ${esc(o)}</div>`).join('')}</div>
              <p class="small">Reaktionen: ${(st.emojis || []).map(e => esc(e.emoji) + ' ' + esc(e.name)).join('  ·  ') || '–'}</p>
              <button class="btn" data-act="advance" data-force="1">Auflösen</button>`;
    } else {
        const answered = st.my && st.my.answered;
        const hidden = st.hidden || [];
        h += `<div class="opts">${q.options.map((o, i) => hidden.includes(i)
                ? `<div class="opt" style="visibility:hidden"></div>`
                : `<button class="opt" style="background:${COLORS[i]}" data-choice="${i}" ${(answered || left <= 0 || !st.can_answer || IS_SPEC) ? 'disabled' : ''}>${SYMBOLS[i]} ${LETTERS[i]}: ${esc(o)}</button>`).join('')}</div>`;
        if (answered) h += '<p>Antwort abgegeben. Die Auflösung folgt.</p>';
        if (st.buzzer && !st.can_answer && !IS_SPEC) {
            h += st.buzz ? `<p>${esc(st.buzz.name)} hat gebuzzt.</p>` : `<button class="btn ok" data-buzz="1">BUZZER</button>`;
        }
        if (!IS_SPEC && !answered && !st.joker_used && left > 0) h += `<button class="btn btn-ghost" data-joker="1">50:50-Joker</button>`;
        if (!IS_SPEC) h += emojiBar();
    }
    return h + '</div>';
}

function renderReveal() {
    const q = st.question;
    let h = `<div class="card"><h2>${esc(q.text)}</h2>${q.image ? revealImageHtml(q, 1) : ''}<div class="opts">${q.options.map((o, i) =>
        `<div class="opt ${i === q.correct ? 'right' : 'wrong'}" style="background:${COLORS[i]}">${LETTERS[i]}: ${esc(o)}</div>`).join('')}</div>`;
    if (IS_HOST) {
        const dist = (st.dist || [0, 0, 0, 0]).map((n, i) => `${LETTERS[i]}: ${n}`).join(' · ');
        const last = st.qno + 1 >= st.total;
        h += `<p class="small">Verteilung: ${dist}</p>
              <h3>Stand</h3>${list((st.ranking || []).slice(0, 5), true)}
              <button class="btn" data-act="advance" data-force="1">${last ? 'Ergebnis zeigen' : 'Nächste Frage'}</button>`;
    } else if (IS_SPEC) {
        h += '<p class="small">Du schaust zu.</p>' + list((st.ranking || []).slice(0, 5), true);
    } else {
        const m = st.my;
        let res = 'Keine Antwort rechtzeitig.';
        if (m && m.answered) res = m.correct ? `Richtig! +${m.points} Punkte` : 'Leider falsch.';
        h += `<p class="result">${res}</p><p>Dein Stand: ${st.my_total} Punkte · Platz ${st.my_place || '–'}</p>${emojiBar()}`;
    }
    return h + '</div>';
}

function renderDone() {
    let h = '<div class="card"><h2>Ergebnis</h2>';
    if (IS_GUEST) h += `<p class="small"><strong>${esc(GAST_HINWEIS)}</strong></p>`;
    if (IS_HOST || IS_SPEC) {
        h += '<table><tr><th>Platz</th><th>Name</th><th>Punkte</th></tr>' +
            (st.ranking || []).map((r, i) => `<tr><td>${i + 1}</td><td>${esc(r.name)}</td><td>${r.score}</td></tr>`).join('') +
            `</table>
             <p>${IS_HOST ? `<a class="btn" href="${URL_ROOM}&csv=1">Rangliste als CSV laden</a>` : ''}
             ${IS_HOST ? '<button class="btn" data-act="start">Neues Quiz mit meinen Fragen</button>' : ''}</p>`;
    } else {
        const medals = ['🥇', '🥈', '🥉'];
        h += '<ol class="podium">' + (st.top || []).map((r, i) => `<li>${medals[i]} ${esc(r.name)} – ${r.score}</li>`).join('') + '</ol>';
        h += `<p>Dein Platz: ${st.my_place || '–'} mit ${st.my_total} Punkten</p>`;
    }
    return h + '</div>';
}

// KI-Testspieler (nur Testkonten): drückt nach kurzer Zeit den Buzzer und beantwortet die Frage über die KI
let kiQ = { qno: null, buzzT: null, ansT: null };
// Developer-Modus: der Host lässt eigene Testkonten mitspielen (Buzzer und Antwort in deren Namen)
const devQ = {};
function devQuizTick() {
    if (!IS_HOST || !st || st.phase !== 'question' || !st.question || !window.DEV_TESTS) return;
    for (const key of window.DEV_TESTS) {
        const k = key + '|' + st.qno;
        if (devQ[k]) continue;
        devQ[k] = true;
        setTimeout(() => devQuizPlay(key, st.qno), 2000 + Math.random() * 4000);
    }
}
async function devQuizPlay(key, qno) {
    try {
        const r = await fetch(URL_ROOM + '&api=state&as=' + encodeURIComponent(key), { cache: 'no-store' });
        const ps = await r.json();
        if (!ps || ps.phase === undefined) return;
        if (ps.phase !== 'question' || ps.qno !== qno || !ps.question) return;
        if (ps.buzzer && !ps.buzz && !ps.can_answer) {
            await fetch(URL_ROOM + '&as=' + encodeURIComponent(key), { method: 'POST', body: new URLSearchParams({ act: 'buzz' }), cache: 'no-store' });
            setTimeout(() => devQuizPlay(key, qno), 2000);
            return;
        }
        if (ps.can_answer && !(ps.my && ps.my.answered)) {
            const body = new URLSearchParams({ code: CODE, question: ps.question.text, options: JSON.stringify(ps.question.options) });
            const kr = await fetch('/modes/quiz/ki_testspieler.php?as=' + encodeURIComponent(key), { method: 'POST', body, cache: 'no-store' });
            const kj = await kr.json();
            if (kj.ok) await fetch(URL_ROOM + '&as=' + encodeURIComponent(key), { method: 'POST', body: new URLSearchParams({ act: 'answer', choice: String(kj.choice) }), cache: 'no-store' });
        }
    } catch (e) { /* nächster Durchlauf */ }
}

function kiQuizTick() {
    if (!IS_TEST || IS_HOST || IS_SPEC || !st || st.phase !== 'question' || !st.question) return;
    const qno = st.qno;
    if (kiQ.qno !== qno) { clearTimeout(kiQ.buzzT); clearTimeout(kiQ.ansT); kiQ = { qno, buzzT: null, ansT: null }; }
    if (st.buzzer && !st.buzz && !st.can_answer && !kiQ.buzzT) {
        kiQ.buzzT = setTimeout(async () => { await post({ act: 'buzz' }); }, 2000 + Math.random() * 3000);
    }
    const answered = st.my && st.my.answered;
    const left = remainingNow() / 1000;
    if (st.can_answer && !answered && !kiQ.ansT && left > 4) {
        kiQ.ansT = 'geplant';
        setTimeout(() => kiQuizAnswer(qno), 3000 + Math.random() * 4000);
    }
}
async function kiQuizAnswer(qno) {
    if (!st || st.phase !== 'question' || st.qno !== qno) return;
    const body = new URLSearchParams({ code: CODE, question: st.question.text, options: JSON.stringify(st.question.options) });
    try {
        const r = await fetch('/modes/quiz/ki_testspieler.php', { method: 'POST', body, cache: 'no-store' });
        const j = await r.json();
        if (!j.ok) return;
        await post({ act: 'answer', choice: String(j.choice) });
    } catch (e) { /* nächster Durchlauf */ }
}

function render() {
    if (st.phase === 'lobby') root.innerHTML = renderLobby();
    else if (st.phase === 'question') root.innerHTML = renderQuestion();
    else if (st.phase === 'reveal') root.innerHTML = renderReveal();
    else root.innerHTML = renderDone();
}

root.addEventListener('change', (e) => {
    if (e.target && e.target.id === 'buzzOn') buzzOn = e.target.checked;
    if (e.target && e.target.id === 'hideCodeOn') { hideCode = e.target.checked; try { localStorage.setItem('kr_hide_code', hideCode ? '1' : '0'); } catch (x) {} render(); }
});

// Tastatur: 1–4 wählt die Antwort, Leertaste drückt den Buzzer (nur wenn gerade möglich)
document.addEventListener('keydown', (e) => {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA')) return;
    if (/^[1-4]$/.test(e.key)) {
        const b = root.querySelector(`button[data-choice="${Number(e.key) - 1}"]`);
        if (b && !b.disabled) { e.preventDefault(); b.click(); }
    } else if (e.key === ' ') {
        const b = root.querySelector('button[data-buzz]');
        if (b && !b.disabled) { e.preventDefault(); b.click(); }
    }
});

root.addEventListener('click', async (e) => {
    const b = e.target.closest('button');
    if (!b || b.disabled) return;
    if (b.dataset.qrToggle !== undefined) {
        showQr = !showQr;
        try { localStorage.setItem('kr_show_qr', showQr ? '1' : '0'); } catch (x) {}
        render();
        return;
    }
    if (b.dataset.buzz !== undefined) {
        const j = await post({ act: 'buzz' });
        flash(j.ok ? '' : (j.error || ''));
        return;
    }
    if (b.dataset.joker !== undefined) {
        const j = await post({ act: 'joker' });
        flash(j.ok ? 'Joker eingesetzt.' : (j.error || ''));
        return;
    }
    if (b.dataset.emoji !== undefined) {
        const j = await post({ act: 'emoji', emoji: b.dataset.emoji });
        flash(j.ok ? '' : (j.error || ''));
        return;
    }
    if (b.dataset.choice !== undefined) {
        flash('');
        const j = await post({ act: 'answer', choice: b.dataset.choice });
        if (!j.ok) flash(j.error || '');
        return;
    }
    if (b.dataset.act === 'start') {
        const j = await post({ act: 'start', buzzer: buzzOn ? '1' : '' });
        if (!j.ok) flash(j.error || ''); else flash('');
    }
    if (b.dataset.act === 'advance') {
        await advance(b.dataset.force === '1');
    }
});

poll();
// Version 1.1
