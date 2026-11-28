// Version 1.0
// KI-Stimme: spricht einen Text (ElevenLabs über ai_voice.php) und veröffentlicht die Audiospur im LiveKit-Raum.
// Aufruf: await KIStimme.sprechen(room, 'Text', 'RAUMCODE');  room = aktive LiveKit-Verbindung des Hosts.
(function () {
    async function sprechen(room, text, code) {
        const LK = window.LivekitClient;
        if (!room || !LK) throw new Error('Keine Raum-Verbindung.');
        const body = new FormData();
        body.append('code', code);
        body.append('text', text);
        const res = await fetch('/ai_voice.php', { method: 'POST', body, cache: 'no-store' });
        if (!res.ok) {
            const j = await res.json().catch(() => ({}));
            throw new Error(j.error || 'Stimme nicht verfügbar.');
        }
        const url = URL.createObjectURL(await res.blob());
        const audio = new Audio(url);
        await audio.play(); // braucht eine Klick-Aktion des Hosts (Browser-Regel)
        const stream = audio.captureStream ? audio.captureStream() : audio.mozCaptureStream();
        const track = stream.getAudioTracks()[0];
        if (!track) { URL.revokeObjectURL(url); throw new Error('Keine Audiospur.'); }
        const pub = await room.localParticipant.publishTrack(new LK.LocalAudioTrack(track), { name: 'ki-stimme' });
        await new Promise((resolve) => {
            audio.addEventListener('ended', resolve, { once: true });
            audio.addEventListener('error', resolve, { once: true });
        });
        try { await room.localParticipant.unpublishTrack(pub.track || pub); } catch (e) {}
        URL.revokeObjectURL(url);
    }
    window.KIStimme = { sprechen };
})();
