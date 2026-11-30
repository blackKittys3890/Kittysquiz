// Version 1.3 – Höher oder tiefer (Solo-Client)
(function () {
    let serie = 0;
    let rekord = Number(localStorage.getItem('kr_hl_rekord') || 0);
    let aktuell = null;
    let naechstes = null;
    let gesperrt = false;

    const el = (id) => document.getElementById(id);
    const herzen = (n) => '❤'.repeat(Math.min(10, Math.max(1, Math.round(n / 2))));

    function zufall(ausschluss) {
        let i;
        do { i = Math.floor(Math.random() * HL_ITEMS.length); } while (ausschluss && HL_ITEMS[i].name === ausschluss.name && HL_ITEMS.length > 1);
        return HL_ITEMS[i];
    }

    function karte(elm, item, verdeckt) {
        elm.innerHTML = '';
        const platz = document.createElement('div');
        if (verdeckt) {
            platz.className = 'hl-platz';
            platz.textContent = '?';
        } else {
            platz.className = 'hl-platz';
            if (!item.bild) {
                platz.textContent = '🧱';
            } else {
                const bild = document.createElement('img');
                bild.src = item.bild;
                bild.alt = item.name;
                bild.onerror = () => { bild.remove(); platz.textContent = '🧱'; };
                platz.appendChild(bild);
            }
        }
        const name = document.createElement('div');
        name.textContent = item.name;
        const wert = document.createElement('div');
        wert.className = verdeckt ? 'hl-verdeckt' : 'hl-herzen';
        wert.textContent = verdeckt ? '?' : herzen(item.herzen) + ' (' + item.herzen + ')';
        elm.append(platz, name, wert);
    }

    function neueRunde() {
        if (HL_ITEMS.length < 2) { el('hlInfo').textContent = 'Noch keine Einträge hinterlegt.'; el('hlB').innerHTML = ''; el('hlA').innerHTML = ''; document.querySelectorAll('.hl-btn[data-wahl]').forEach(b => b.disabled = true); return; }
        aktuell = zufall(null);
        naechstes = zufall(aktuell);
        gesperrt = false;
        karte(el('hlA'), aktuell, false);
        karte(el('hlB'), naechstes, true);
        el('hlInfo').textContent = 'Ist der nächste Wert höher oder tiefer?';
        el('hlNeu').style.display = 'none';
        document.querySelectorAll('.hl-btn[data-wahl]').forEach(b => b.disabled = false);
        stand();
    }

    function stand() {
        el('hlSerie').textContent = serie;
        el('hlRekord').textContent = rekord;
    }

    function wahl(w) {
        if (gesperrt || !aktuell) return;
        gesperrt = true;
        const hoeher = naechstes.herzen > aktuell.herzen;
        const gleich = naechstes.herzen === aktuell.herzen;
        karte(el('hlB'), naechstes, false);
        // Gleiche Werte zählen als richtig
        const richtig = gleich || (w === 'hoeher' ? hoeher : !hoeher);
        if (richtig) {
            serie++;
            if (serie >= 10) { fetch('/modes/higher_lower/hl_streak.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'serie=' + serie, credentials: 'same-origin' }).catch(() => {}); }
            if (serie > rekord) { rekord = serie; localStorage.setItem('kr_hl_rekord', String(rekord)); }
            el('hlInfo').textContent = gleich ? 'Gleich viel. Das zählt als richtig.' : 'Richtig! Weiter so.';
            aktuell = naechstes;
            setTimeout(() => {
                naechstes = zufall(aktuell);
                gesperrt = false;
                karte(el('hlA'), aktuell, false);
                karte(el('hlB'), naechstes, true);
                el('hlInfo').textContent = 'Ist der nächste Wert höher oder tiefer?';
                stand();
            }, 1200);
        } else {
            el('hlInfo').textContent = 'Leider falsch. Deine Serie war ' + serie + '.';
            serie = 0;
            el('hlNeu').style.display = '';
            document.querySelectorAll('.hl-btn[data-wahl]').forEach(b => b.disabled = true);
            stand();
        }
    }

    document.querySelectorAll('.hl-btn[data-wahl]').forEach(b => b.addEventListener('click', () => wahl(b.dataset.wahl)));
    el('hlNeu').addEventListener('click', neueRunde);
    neueRunde();
})();
// Version 1.3
