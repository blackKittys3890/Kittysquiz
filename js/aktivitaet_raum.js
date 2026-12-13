// Version 1.4 – Activity-Raum (Client). Status alle 2 Sekunden, Kamera und Mikro über LiveKit (wie im Board).
(function () {
    const API = '/modes/aktivitaet/raum_api.php';
    const $ = (id) => document.getElementById(id);
    const LK = window.LivekitClient;
    let zuletzt = null;
    let kartenSig = '';
    let camSigZuletzt = '';
    let room = null;
    const videoCache = new Map();   // Person-ID -> { sid, el }, damit das Video nicht bei jeder Abfrage neu entsteht
    const audioEls = new Map();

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

    // ---------- Kamera und Mikrofon (LiveKit, wie im Board) ----------

    // Track und Zustand einer Person; die eigene Person ist der lokale Teilnehmer
    function mediaFor(id) {
        if (!room) return { track: null, micOn: false, camOn: false };
        const teilnehmer = id === RD_ME ? room.localParticipant : room.remoteParticipants.get(id);
        if (!teilnehmer) return { track: null, micOn: false, camOn: false };
        const cam = teilnehmer.getTrackPublication(LK.Track.Source.Camera);
        const mic = teilnehmer.getTrackPublication(LK.Track.Source.Microphone);
        const camOn = !!(cam && cam.track && !cam.isMuted);
        return { track: camOn ? cam.track : null, camOn, micOn: !!(mic && !mic.isMuted) };
    }

    // Video nur neu anlegen, wenn sich der Track ändert
    function videoFor(id, track, mirror) {
        if (!track) { videoCache.delete(id); return null; }
        const c = videoCache.get(id);
        if (c && c.sid === track.sid) {
            c.el.style.transform = mirror ? 'scaleX(-1)' : '';
            return c.el;
        }
        videoCache.delete(id);
        const v = track.attach();
        v.playsInline = true;
        v.muted = true;
        v.style.width = '100%';
        v.style.height = '100%';
        v.style.objectFit = 'cover';
        v.style.transform = mirror ? 'scaleX(-1)' : '';
        videoCache.set(id, { sid: track.sid, el: v });
        return v;
    }

    function neuZeichnen() {
        kartenSig = '';
        camSigZuletzt = '';
        if (zuletzt) zeichne(zuletzt);
        kamAktualisieren();
    }

    async function verbinden() {
        if (!LK) { console.error('LiveKit konnte nicht geladen werden.'); return; }
        try {
            const res = await fetch('/api/livekit_token.php?code=' + encodeURIComponent(RD_CODE), { cache: 'no-store' });
            const data = await res.json();
            if (!res.ok || !data.token) throw new Error(data.error || 'kein Zugang');

            room = new LK.Room({ adaptiveStream: true, dynacast: true });
            const E = LK.RoomEvent;
            for (const ev of [E.ParticipantConnected, E.ParticipantDisconnected, E.TrackMuted, E.TrackUnmuted,
                E.LocalTrackPublished, E.LocalTrackUnpublished]) {
                room.on(ev, neuZeichnen);
            }
            room.on(E.TrackSubscribed, (track, pub, teilnehmer) => {
                if (track.kind === 'audio') {
                    const a = track.attach();
                    a.style.display = 'none';
                    document.body.append(a);
                    audioEls.set(teilnehmer.identity, a);
                }
                neuZeichnen();
            });
            room.on(E.TrackUnsubscribed, (track, pub, teilnehmer) => {
                if (track.kind === 'audio') audioEls.delete(teilnehmer.identity);
                track.detach().forEach((a) => a.remove());
                neuZeichnen();
            });
            room.on(E.Disconnected, () => { room = null; setTimeout(verbinden, 6000); });

            await room.connect(data.url, data.token);
            neuZeichnen();
        } catch (e) {
            console.error('LiveKit-Verbindung:', e);
            room = null;
            setTimeout(verbinden, 6000);
        }
    }

    function kamAktualisieren() {
        const camBtn = $('rdKamBtn'), micBtn = $('rdMicBtn');
        if (!camBtn || !micBtn) return;
        const lp = room ? room.localParticipant : null;
        const camOn = !!(lp && lp.isCameraEnabled);
        const micOn = !!(lp && lp.isMicrophoneEnabled);
        camBtn.textContent = camOn ? '📷 Kamera aus' : '📷 Kamera an';
        micBtn.textContent = micOn ? '🎤 Mikro aus' : '🎤 Mikro an';
    }

    function baueKnoepfe() {
        const bar = $('krBar');
        if (!bar) return;
        const camBtn = document.createElement('button');
        camBtn.type = 'button';
        camBtn.id = 'rdKamBtn';
        camBtn.addEventListener('click', async () => {
            if (!room) return;
            try { await room.localParticipant.setCameraEnabled(!room.localParticipant.isCameraEnabled); }
            catch (e) { alert('Kamera konnte nicht gestartet werden: ' + e.message); }
            neuZeichnen();
        });
        const micBtn = document.createElement('button');
        micBtn.type = 'button';
        micBtn.id = 'rdMicBtn';
        micBtn.addEventListener('click', async () => {
            if (!room) return;
            try { await room.localParticipant.setMicrophoneEnabled(!room.localParticipant.isMicrophoneEnabled); }
            catch (e) { alert('Mikrofon konnte nicht gestartet werden: ' + e.message); }
            neuZeichnen();
        });
        bar.append(camBtn, micBtn);
        kamAktualisieren();
    }

    // ---------- Spielstand ----------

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
            zuletzt = j;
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

        // Spielart der Runde anzeigen
        const artNamen = { zeichnen: '🎨 Zeichnen', pantomime: '🤸 Pantomime', tabu: '🚫 Tabu' };
        $('rdArt').textContent = r && artNamen[r.spielart] ? artNamen[r.spielart] : '';

        // Die Person, die gerade dran ist, steht in der Mitte
        const dranName = r && !r.beendet ? r.zeichner_name : '';
        $('rdDran').textContent = dranName ? '✏️ ' + dranName : '';

        // Alle anderen Spieler als Karten links und rechts verteilen
        const links = $('rdLinks'), rechts = $('rdRechts');
        const andere = j.spieler.filter((p) => !(r && !r.beendet && r.zeichner_id === p.id));
        // Nur neu aufbauen, wenn sich etwas geändert hat
        const sig = JSON.stringify([RD_HOST, r ? [r.zeichner_id, r.beendet] : null,
            andere.map((p) => { const m = mediaFor(p.id); return [p.id, p.name, p.punkte, p.online, m.track ? m.track.sid : null, m.micOn]; })]);
        if (sig !== kartenSig) {
            kartenSig = sig;
            links.textContent = '';
            rechts.textContent = '';
            andere.forEach((p, i) => {
                const karte = document.createElement('div');
                karte.className = 'akt-karte-spieler' + (p.online ? '' : ' offline');
                const m = mediaFor(p.id);
                const video = videoFor(p.id, m.track, p.id === RD_ME);
                if (video) { video.className = 'akt-video'; karte.appendChild(video); }
                const name = document.createElement('div');
                name.className = 'akt-spielername';
                name.textContent = p.name + (m.micOn ? ' 🎤' : '');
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
        const dranM = r && !r.beendet ? mediaFor(r.zeichner_id) : { track: null };
        const camSig = JSON.stringify([r ? r.zeichner_id : null, r && !r.beendet, dranM.track ? dranM.track.sid : null]);
        if (camSig !== camSigZuletzt) {
            camSigZuletzt = camSig;
            const cam = $('rdCam');
            cam.textContent = '';
            if (dranM.track) {
                const v = videoFor(r.zeichner_id, dranM.track, r.zeichner_id === RD_ME);
                if (v) { v.className = 'akt-video akt-video-gross'; cam.appendChild(v); }
            }
        }
        kamAktualisieren();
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
    baueKnoepfe();
    verbinden();
    laden();
    setInterval(laden, 2000);
})();
// Version 1.4
