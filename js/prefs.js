// Version 1.0 – Kontoeinstellungen im Browser: Farbenblind-Modus und Vorlesen (window.KR_PREFS kommt vom Server).
(function () {
    const p = window.KR_PREFS || {};
    const anwenden = () => { if (document.body) document.body.classList.toggle('farbenblind', !!p.farbenblind); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', anwenden); else anwenden();
    window.KRPrefs = {
        farbenblind: !!p.farbenblind,
        vorlesen: !!p.vorlesen,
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
