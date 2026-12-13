// Version 1.3 – Activity-Raum (Client). Fragt den Status alle 2 Sekunden ab, Kamera über KRCams.
(function () {
    const API = '/modes/aktivitaet/raum_api.php';
    const $ = (id) => document.getElementById(id);
    let zuletzt = null;
    let kartenSig = '';
    let camSigZuletzt = '';

    // Kamera und Mikrofon wie in den anderen Modi (kr-cams.js)
    KRCams.init({
        code: RD_CODE,
        myId: RD_ME,
        onUpdate: () => { kartenSig = ''; camSigZuletzt = ''; },
    });
    const krBar = $('krBar');
    if (krBar) {
        const camBtn = document.createElement('button');
        camBtn.type = 'button';
        const micBtn = document.createElement('button');
        micBtn.type = 'button';
        const kamAktualisieren = () => {
            camBtn.textContent = KRCams.isCamOn() ? '📷 Kamera aus' : '📷 Kamera an';
            const m = KRCams.micState();
            micBtn.textContent = (m.started && m.enabled) ? '🎤 Mikro aus' : '🎤 Mikro an';
            kartenSig = ''; camSigZuletzt = '';
        };
        camBtn.addEventListener('click', async () => {
            try { await KRCams.toggle(); } catch (e) { alert('Kamera konnte nicht gestartet werden: ' + e.message); }
            kamAktualisieren();
        });
        micBtn.addEventListener('click', async () => {
            try { await KRCams.toggleMic(); } catch (e) { alert('Mikrofon konnte nicht gestartet werden: ' + e.message); }
            kamAktualisieren();
        });
        krBar.append(camBtn, micBtn);
        kamAktualisieren();
    }

    const fehlertexte = {
        room: 'Raum nicht gefunden.',
        not_member: 'Du bist nicht im Raum.',
        host_only: 'Nur der Gastgeber kann das.',
        players: 'Mindestens zwei aktive Spieler brauchen wir.',
        no_terms: 'Keine Begriffe da. Lege eine Kategorie mit dem Modus „Activity-Modus“ an.',
        no_round: 'Es läuft gerade keine Runde.',
        guesser: 'Diese Person kann nicht den Treffer bekommen.',
        login: 'Bitte anmelden.',
    };

    async function laden() {
        try {
            const res = await fetch(API + '?code=' + encodeURIComponent(RD_CODE) + '&action=state', { cache: 'no-store', credentials: 'same-origin' });
            const text = await res.text();
            let j;
            try { j = JSON.parse(text); } catch (e) {
                console.error('Raum-API keine JSON-Antwort (HTTP ' + res.status + '):', text.slice(0, 500));
                $('rdInfo').textContent = 'Serverfehler beim Laden (HTTP ' + res.status + ').';
                return;
            }
            if (!j.ok) { $('rdInfo').textContent = fehlertexte[j.error] || 'Fehler beim Laden.'; return; }
            zeichne(j);
        } catch (e) {
            console.error('Raum-API Verbindung:', e);
            $('rdInfo').textContent = 'Verbindung verloren, es wird erneut versucht.';
        }
    }

    // Countdown: Restzeit kommt vom Server, zwischen den Abfragen zählt der Browser selbst weiter
    let restzeit = null;
    function zeigeZeit(rest, vorbei) {
        restzeit = vorbei ? 0 : rest;
        $('rdZeit').textContent = vorbei ? '' : (restzeit > 0 ? restzeit + ' s' : 'Zeit ist um!');
    }
    setInterval(() => {
        if (restzeit !== null && restzeit > 0) {
            restzeit--;
            $('rdZeit').textContent = restzeit > 0 ? restzeit + ' s' : 'Zeit ist um!';
        }
    }, 1000);

    function zeichne(j) {
        const r = j.runde;
        if (!r) {
            $('rdRunde').textContent = 'Noch keine Runde';
            $('rdBegriff').textContent = '';
            $('rdTabu').textContent = '';
            $('rdInfo').textContent = RD_HOST ? 'Starte die erste Runde.' : 'Warte, bis der Gastgeber eine Runde startet.';
        } else {
            $('rdRunde').textContent = 'Runde ' + r.nr + ' · Zeichnet: ' + r.zeichner_name;
            $('rdBegriff').textContent = r.begriff ? r.begriff : (r.beendet ? '' : '??? (nur der Zeichnende sieht den Begriff)');
            $('rdTabu').textContent = r.tabu && r.tabu.length ? 'Verboten: ' + r.tabu.join(', ') : '';
            zeigeZeit(r.restzeit, r.beendet);
            if (r.ich_zeichne && !r.beendet) {
                $('rdInfo').textContent = 'Du bist dran. Zeichne, pantomimiere oder beschreibe den Begriff.';
            } else if (r.beendet) {
                $('rdInfo').textContent = 'Runde vorbei.';
            } else {
                $('rdInfo').textContent = 'Rate, was gezeichnet wird.';
            }
        }

        // Die Person, die gerade dran ist, steht in der Mitte
        // Spielart der Runde anzeigen
        const artNamen = { zeichnen: '🎨 Zeichnen', pantomime: '🤸 Pantomime', tabu: '🚫 Tabu' };
        $('rdArt').textContent = r && artNamen[r.spielart] ? artNamen[r.spielart] : '';

        const dranName = r && !r.beendet ? r.zeichner_name : '';
        $('rdDran').textContent = dranName ? '✏️ ' + dranName : '';

        // Alle anderen Spieler als Karten links und rechts verteilen
        const links = $('rdLinks'), rechts = $('rdRechts');
        const andere = j.spieler.filter((p) => !(r && !r.beendet && r.zeichner_id === p.id));
        // Nur neu aufbauen, wenn sich etwas geändert hat (sonst flackern die Videos)
        const sig = JSON.stringify([RD_HOST, r ? [r.zeichner_id, r.beendet] : null,
            andere.map((p) => [p.id, p.name, p.punkte, p.online, KRCams.showsVideo(p.id), KRCams.isMicOn(p.id)]),
            KRCams.isCamOn()]);
        if (sig !== kartenSig) {
        kartenSig = sig;
        links.textContent = '';
        rechts.textContent = '';
        andere.forEach((p, i) => {
            const karte = document.createElement('div');
            karte.className = 'akt-karte-spieler' + (p.online ? '' : ' offline');
            const video = KRCams.createVideo(p.id, p.id === RD_ME);
            if (video) { video.className = 'akt-video'; karte.appendChild(video); }
            const name = document.createElement('div');
            name.className = 'akt-spielername';
            name.textContent = p.name;
            const punkte = document.createElement('div');
            punkte.className = 'akt-spielerpunkte';
            punkte.textContent = p.punkte + ' Punkte' + (p.online ? '' : ' · offline');
            karte.appendChild(name);
            karte.appendChild(punkte);
            if (RD_HOST && r && !r.beendet && r.zeichner_id !== p.id) {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'akt-erraten';
                b.textContent = '✅ hat erraten';
                b.addEventListener('click', () => aktion('guess', { discord_id: p.id }));
                karte.appendChild(b);
            }
            (i % 2 === 0 ? links : rechts).appendChild(karte);
        });
        }

        // Kamera der Person in der Mitte
        const camSig = JSON.stringify([r ? r.zeichner_id : null, r && !r.beendet, r ? KRCams.showsVideo(r.zeichner_id) : false]);
        if (camSig !== camSigZuletzt) {
            camSigZuletzt = camSig;
            const cam = $('rdCam');
            cam.textContent = '';
            if (r && !r.beendet) {
                const v = KRCams.createVideo(r.zeichner_id, r.zeichner_id === RD_ME);
                if (v) { v.className = 'akt-video akt-video-gross'; cam.appendChild(v); }
            }
        }
    }

    async function aktion(name, extra) {
        const body = new URLSearchParams(Object.assign({ code: RD_CODE, action: name }, extra || {}));
        try {
            const res = await fetch(API, { method: 'POST', body, credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
            const j = await res.json();
            if (!j.ok) $('rdInfo').textContent = fehlertexte[j.error] || 'Das hat nicht geklappt.';
            laden();
        } catch (e) {
            $('rdInfo').textContent = 'Das hat nicht geklappt. Bitte nochmal.';
        }
    }

    if (RD_HOST) {
        const neu = $('rdNeu'), ende = $('rdEnde');
        if (neu) neu.addEventListener('click', () => aktion('new'));
        if (ende) ende.addEventListener('click', () => aktion('end'));
    }
    laden();
    setInterval(laden, 2000);
})();
// Version 1.0
