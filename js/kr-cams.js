// Version 3.2
// Gemeinsame Kamera und Mikrofon für alle Spielmodi über LiveKit (wie Eingeschult).
// Benötigt vorher: <script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.js"></script>
const KRCams = (() => {
    const LK = window.LivekitClient;
    const IS_MOBILE = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);

    let roomCode = '';
    let myId = '';
    let onUpdate = () => {};
    let room = null;
    const audioEls = new Map();   // id -> verstecktes <audio>-Element für den Ton dieser Person
    const videoCache = new Map(); // "id|slot" -> { sid, el }

    function participantFor(id) {
        if (!room) return null;
        if (id === myId) return room.localParticipant;
        return room.remoteParticipants.get(id) || null;
    }

    function cameraTrack(id) {
        const p = participantFor(id);
        if (!p) return null;
        const pub = p.getTrackPublication(LK.Track.Source.Camera);
        return pub && pub.track && !pub.isMuted ? pub.track : null;
    }

    function showsVideo(id) {
        return !!cameraTrack(id);
    }

    function trackFor(id) {
        return cameraTrack(id);
    }

    // Videoelement für eine Kachel. Jede Stelle im Layout (slot) bekommt ihr eigenes Element,
    // damit dasselbe Bild nicht an zwei Stellen gleichzeitig hängt und sich gegenseitig verschiebt.
    function createVideo(id, mirror, slot) {
        const key = id + '|' + (slot || 'default');
        const track = cameraTrack(id);
        if (!track) {
            const c = videoCache.get(key);
            if (c) { try { c.track.detach(c.el); } catch (e) {} videoCache.delete(key); }
            return null;
        }
        const c = videoCache.get(key);
        if (c && c.sid === track.sid) {
            c.el.style.transform = mirror ? 'scaleX(-1)' : '';
            return c.el;
        }
        if (c) { try { c.track.detach(c.el); } catch (e) {} }
        const v = track.attach();
        v.playsInline = true;
        v.muted = true;
        if (mirror) v.style.transform = 'scaleX(-1)';
        videoCache.set(key, { sid: track.sid, el: v, track });
        return v;
    }

    function micStateOf(p) {
        return !!(p && p.isMicrophoneEnabled);
    }

    function isMicOn(id) {
        return micStateOf(participantFor(id));
    }

    // Für die Kachel-Knöpfe: gestartet (Mikro existiert) und an
    function micState() {
        const lp = room ? room.localParticipant : null;
        return { started: !!(lp && lp.getTrackPublication(LK.Track.Source.Microphone)), enabled: !!(lp && lp.isMicrophoneEnabled) };
    }

    function isCamOn() {
        return !!(room && room.localParticipant.isCameraEnabled);
    }

    async function toggle() {
        if (!room) return false;
        const lp = room.localParticipant;
        await lp.setCameraEnabled(!lp.isCameraEnabled);
        onUpdate();
        return !!lp.isCameraEnabled;
    }

    async function toggleMic() {
        if (!room) return micState();
        const lp = room.localParticipant;
        await lp.setMicrophoneEnabled(!lp.isMicrophoneEnabled);
        onUpdate();
        return micState();
    }

    function redraw() {
        onUpdate();
    }

    async function connect() {
        if (!LK) { console.warn('LiveKit konnte nicht geladen werden'); return; }
        try {
            const res = await fetch('/api/livekit_token.php?code=' + encodeURIComponent(roomCode), { cache: 'no-store' });
            const data = await res.json();
            if (!res.ok || !data.token) throw new Error(data.error || 'kein Zugang');

            room = new LK.Room({
                adaptiveStream: true,
                dynacast: true,
                videoCaptureDefaults: {
                    resolution: IS_MOBILE ? { width: 320, height: 180, frameRate: 15 } : { width: 640, height: 360, frameRate: 20 },
                },
            });
            const E = LK.RoomEvent;
            for (const ev of [E.ParticipantConnected, E.ParticipantDisconnected, E.TrackMuted, E.TrackUnmuted, E.LocalTrackPublished, E.LocalTrackUnpublished]) {
                room.on(ev, redraw);
            }
            room.on(E.TrackSubscribed, (track, pub, participant) => {
                if (track.kind === 'audio') {
                    const a = track.attach();
                    a.style.display = 'none';
                    document.body.append(a);
                    audioEls.set(participant.identity, a);
                }
                redraw();
            });
            room.on(E.TrackUnsubscribed, (track, pub, participant) => {
                if (track.kind === 'audio') {
                    track.detach().forEach(a => a.remove());
                    audioEls.delete(participant.identity);
                }
                redraw();
            });
            room.on(E.Disconnected, () => { room = null; redraw(); setTimeout(connect, 6000); });

            await room.connect(data.url, data.token);
            redraw();
        } catch (e) {
            console.warn('Kamera-Verbindung fehlgeschlagen', e);
            room = null;
            setTimeout(connect, 6000);
        }
    }

    function init(options) {
        roomCode = options.code;
        myId = options.myId;
        onUpdate = options.onUpdate || (() => {});
        window.addEventListener('pagehide', () => { if (room) room.disconnect(); });
        connect();
    }

    return {
        init,
        toggle,
        toggleMic,
        micState,
        isMicOn,
        showsVideo,
        trackFor,
        createVideo,
        isCamOn,
        redraw,
        getRoom: () => room,
    };
})();