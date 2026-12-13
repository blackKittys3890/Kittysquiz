// Version 1.0 – Höher oder tiefer im Raum (Client). Fragt den Status alle 2 Sekunden ab.
(function () {
    const API = '/modes/higher_lower/raum_api.php';
    const $ = (id) => document.getElementById(id);
    const fehler = {
        room: 'Raum nicht gefunden.', not_member: 'Du bist nicht im Raum.', host_only: 'Nur der Gastgeber kann das.',
        no_items: 'Es gibt noch keine Einträge. Lege eine Kategorie mit dem Modus „Höher oder tiefer“ an.',
        no_round: 'Es läuft gerade keine Runde.', wahl: 'Ungültige Wahl.', login: 'Bitte anmelden.',
    };

    function karte(elm, eintrag, verdeckt) {
        elm.textContent = '';
        const platz = document.createElement('div');
        platz.className = 'hl-platz';
        if (verdeckt || !eintrag) {
            platz.textContent = '?';
        } else if (!eintrag.bild) {
            platz.textContent = '🧱';
        } else {
            const img = document.createElement('img');
            img.src = eintrag.bild;
            img.alt = eintrag.name;
            img.onerror = () => { img.remove(); platz.textContent = '🧱'; };
            platz.appendChild(img);
        }
        const name = document.createElement('div');
        name.textContent = verdeckt || !eintrag ? '???' : eintrag.name;
        const wert = document.createElement('div');
        wert.className = verdeckt || !eintrag ? 'hl-verdeckt' : 'hl-herzen';
        wert.textContent = verdeckt || !eintrag ? '?' : eintrag.herzen + ' Herzen';
        elm.append(platz, name, wert);
    }

    async function laden() {
        try {
            const res = await fetch(API + '?code=' + encodeURIComponent(HR_CODE) + '&action=state', { cache: 'no-store', credentials: 'same-origin' });
            const text = await res.text();
            let j;
            try { j = JSON.parse(text); } catch (e) {
                console.error('Raum-API keine JSON-Antwort (HTTP ' + res.status + '):', text.slice(0, 500));
                $('hrInfo').textContent = 'Serverfehler beim Laden (HTTP ' + res.status + ').';
                return;
            }
            if (!j.ok) { $('hrInfo').textContent = fehler[j.error] || 'Fehler beim Laden.'; return; }
            zeichne(j);
        } catch (e) {
            console.error('Raum-API Verbindung:', e);
            $('hrInfo').textContent = 'Verbindung verloren, es wird erneut versucht.';
        }
    }

    function zeichne(j) {
        const r = j.runde;
        karte($('hrA'), r ? r.a : null, false);
        karte($('hrB'), r && r.b ? r.b : null, !(r && r.aufgedeckt));

        let info = '';
        if (!r) info = HR_HOST ? 'Starte die erste Runde.' : 'Warte auf eine Runde des Gastgebers.';
        else if (r.aufgedeckt) info = 'Aufgedeckt. Richtige Tipps haben einen Punkt bekommen.';
        else info = 'Ist der zweite Wert höher oder tiefer? Tippe. Getippt: ' + j.tipps + ' von ' + j.spieler.length;
        if (j.mein_tipp && r && !r.aufgedeckt) info += ' · Dein Tipp: ' + (j.mein_tipp === 'hoeher' ? 'höher' : 'tiefer');
        $('hrInfo').textContent = info;

        const aktiv = !!(r && !r.aufgedeckt);
        $('hrHoeher').disabled = !aktiv || !!j.mein_tipp;
        $('hrTiefer').disabled = !aktiv || !!j.mein_tipp;
        if (HR_HOST) {
            const auf = $('hrAuf'); if (auf) auf.disabled = !aktiv;
        }

        const liste = $('hrSpieler');
        liste.textContent = '';
        j.spieler.forEach((p) => {
            const zeile = document.createElement('div');
            zeile.className = 'hl-info';
            let text = p.name + ' · ' + p.punkte + ' Punkte';
            if (r && !r.aufgedeckt && p.getippt) text += ' · hat getippt';
            if (r && r.aufgedeckt && p.tipp) text += ' · ' + (p.tipp === 'hoeher' ? 'höher' : 'tiefer');
            zeile.textContent = text;
            liste.appendChild(zeile);
        });
    }

    async function aktion(name, extra) {
        const body = new URLSearchParams(Object.assign({ code: HR_CODE, action: name }, extra || {}));
        try {
            const res = await fetch(API, { method: 'POST', body, credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
            const j = await res.json();
            if (!j.ok) $('hrInfo').textContent = fehler[j.error] || 'Das hat nicht geklappt.';
        } catch (e) {
            $('hrInfo').textContent = 'Das hat nicht geklappt. Bitte nochmal.';
        }
        laden();
    }

    $('hrHoeher').addEventListener('click', () => aktion('tipp', { wahl: 'hoeher' }));
    $('hrTiefer').addEventListener('click', () => aktion('tipp', { wahl: 'tiefer' }));
    if (HR_HOST) {
        const neu = $('hrNeu'), auf = $('hrAuf');
        if (neu) neu.addEventListener('click', () => aktion('new'));
        if (auf) auf.addEventListener('click', () => aktion('reveal'));
    }
    laden();
    setInterval(laden, 2000);
})();
// Version 1.0
