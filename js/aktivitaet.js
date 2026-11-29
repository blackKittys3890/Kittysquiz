// Version 1.0 – Aktivitäts-Modus: 60-Sekunden-Timer und Zähler (nur im Browser)
(function () {
    const zeit = document.getElementById('aktZeit');
    if (!zeit) return;
    let rest = 60, laeuft = false, timer = null;
    const info = document.getElementById('aktInfo');
    const start = document.getElementById('aktStart');
    const erraten = document.getElementById('aktErraten');
    const ende = () => { clearInterval(timer); laeuft = false; info.textContent = 'Zeit ist um!'; };

    start.addEventListener('click', () => {
        if (laeuft) return;
        laeuft = true;
        info.textContent = '';
        timer = setInterval(() => {
            rest--;
            zeit.textContent = rest;
            if (rest <= 0) { rest = 0; ende(); }
        }, 1000);
    });
    erraten.addEventListener('click', () => {
        if (!laeuft) return;
        clearInterval(timer);
        laeuft = false;
        info.textContent = 'Erraten nach ' + (60 - rest) + ' Sekunden. Stark!';
    });
})();
// Version 1.0
