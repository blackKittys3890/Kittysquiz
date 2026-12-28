// Version 1.1 – Kontoeinstellungen im Browser (window.KR_PREFS kommt vom Server).
(function () {
    const p = window.KR_PREFS || {};
    const anwenden = () => {
        if (!document.body) return;
        document.body.classList.toggle('farbenblind', !!p.farbenblind);
        document.body.classList.toggle('board-size-compact', p.board_size === 'compact');
        document.body.classList.toggle('board-size-large', p.board_size === 'large');
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', anwenden); else anwenden();
    window.KRPrefs = {
        farbenblind: !!p.farbenblind,
        vorlesen: !!p.vorlesen,
        boardSize: p.board_size || 'auto',
        // Liest einen Text vor, nur wenn Vorlesen eingeschaltet ist
        sprich(text) {
            if (!p.vorlesen || !text || !('speechSynthesis' in window)) return;
            const u = new SpeechSynthesisUtterance(text);
            u.lang = 'de-DE';
            const v = speechSynthesis.getVoices().find(x => /^de/i.test(x.lang));
            if (v) u.voice = v;
            speechSynthesis.cancel();
            speechSynthesis.speak(u);
        }
    };
})();
