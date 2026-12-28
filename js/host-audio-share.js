(function () {
    const config = window.KRHostAudioShareConfig;
    if (!config) return;

    const button = document.getElementById('hmAudioBtn');
    const sourceSelect = document.getElementById('hmAudioSource');
    const status = document.getElementById('hmAudioStatus');
    let room = config.usePageRoom ? (window.KRHostAudioRoom || null) : null;
    let standaloneRoom = null;
    let connecting = false;
    let sharingBusy = false;
    let shareTrack = null;
    let shareStream = null;
    let micWasEnabled = false;

    function setStatus(message) {
        if (status) status.textContent = message;
    }

    function updateButton() {
        if (!button) return;
        button.disabled = !room || !config.isHost || sharingBusy;
        button.textContent = shareTrack ? '⏹ Ton-Teilen beenden' : '🔊 Ton für alle teilen';
        button.classList.toggle('is-on', !!shareTrack);
    }

    function setRoom(nextRoom) {
        if (room === nextRoom) return;
        if (shareTrack) stopSharing();
        room = nextRoom;
        setStatus(room ? 'Audioverbindung bereit.' : 'Audioverbindung getrennt.');
        updateButton();
    }

    window.KRHostAudioShare = { setRoom: setRoom };

    function loadLiveKit() {
        if (window.LivekitClient) return Promise.resolve(window.LivekitClient);
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.js';
            script.onload = () => window.LivekitClient
                ? resolve(window.LivekitClient)
                : reject(new Error('LiveKit wurde nicht initialisiert.'));
            script.onerror = () => reject(new Error('LiveKit konnte nicht geladen werden.'));
            document.head.append(script);
        });
    }

    function subscribeSharedAudio(publication, participant, ownerId) {
        const ownerPrefix = 'kr-audio-' + ownerId + '-';
        if (publication.trackName !== 'shared-audio' || participant.identity.indexOf(ownerPrefix) === 0) return;
        if (typeof publication.setSubscribed !== 'function') return;
        publication.setSubscribed(true).catch(error => {
            setStatus('Geteilter Ton konnte nicht abonniert werden: ' + error.message);
        });
    }

    async function connectStandalone() {
        if (config.usePageRoom || connecting || room) return;
        connecting = true;
        try {
            const LK = await loadLiveKit();
            const response = await fetch('/api/livekit_token.php?code=' + encodeURIComponent(config.code) + '&purpose=shared_audio', {
                cache: 'no-store',
            });
            const data = await response.json();
            if (!response.ok && [401, 403, 404].includes(response.status)) {
                setStatus('Audioverbindung nicht möglich: ' + (data.error || response.status));
                return;
            }
            if (!response.ok || !data.token || !data.url || !data.ownerId) {
                throw new Error(data.error || 'Kein Audiozugang für diesen Raum.');
            }

            const audioRoom = new LK.Room({ autoSubscribe: false, adaptiveStream: true, dynacast: true });
            const events = LK.RoomEvent;
            audioRoom.on(events.TrackPublished, (publication, participant) => {
                subscribeSharedAudio(publication, participant, data.ownerId);
            });
            audioRoom.on(events.ParticipantConnected, participant => {
                participant.trackPublications.forEach(publication => {
                    subscribeSharedAudio(publication, participant, data.ownerId);
                });
            });
            audioRoom.on(events.TrackSubscribed, (track, publication) => {
                if (track.kind !== 'audio' || publication.trackName !== 'shared-audio') return;
                const element = track.attach();
                element.autoplay = true;
                element.playsInline = true;
                element.style.display = 'none';
                document.body.append(element);
            });
            audioRoom.on(events.TrackUnsubscribed, (track, publication) => {
                if (track.kind === 'audio' && publication.trackName === 'shared-audio') {
                    track.detach().forEach(element => element.remove());
                }
            });
            audioRoom.on(events.Disconnected, () => {
                if (room === audioRoom) {
                    room = null;
                    standaloneRoom = null;
                    updateButton();
                    setStatus('Audioverbindung getrennt; neuer Verbindungsversuch läuft.');
                    setTimeout(connectStandalone, 5000);
                }
            });

            await audioRoom.connect(data.url, data.token);
            room = audioRoom;
            standaloneRoom = audioRoom;
            setStatus('Audioverbindung bereit.');
            updateButton();
        } catch (error) {
            setStatus('Audioverbindung fehlgeschlagen: ' + error.message);
            setTimeout(connectStandalone, 7000);
        } finally {
            connecting = false;
        }
    }

    async function refreshSources() {
        if (!sourceSelect || !navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
        const selected = sourceSelect.value;
        try {
            const devices = (await navigator.mediaDevices.enumerateDevices()).filter(device => device.kind === 'audioinput');
            sourceSelect.replaceChildren(new Option('Tab-/Systemton (beim Start auswählen)', ''));
            devices.forEach(device => sourceSelect.append(new Option(device.label || 'Audioeingang', device.deviceId)));
            sourceSelect.value = selected;
        } catch (error) {
            setStatus('Audioquellen konnten nicht geladen werden: ' + error.message);
        }
    }

    async function stopSharing() {
        if (sharingBusy) {
            if (shareTrack) setTimeout(stopSharing, 0);
            return;
        }
        sharingBusy = true;
        updateButton();
        const activeRoom = room;
        const track = shareTrack;
        const stream = shareStream;
        const restoreMic = micWasEnabled;
        let stopError = '';
        shareTrack = null;
        shareStream = null;
        micWasEnabled = false;

        if (activeRoom && track) {
            try {
                await activeRoom.localParticipant.unpublishTrack(track);
            } catch (error) {
                stopError = 'Tonspur konnte nicht getrennt werden: ' + error.message;
            }
        }
        if (stream) {
            try {
                stream.getTracks().forEach(mediaTrack => mediaTrack.stop());
            } catch (error) {
                stopError = (stopError ? stopError + ' ' : '') + 'Freigabe konnte nicht vollständig beendet werden: ' + error.message;
            }
        }
        if (restoreMic && activeRoom && activeRoom.localParticipant && !activeRoom.localParticipant.isMicrophoneEnabled) {
            try {
                await activeRoom.localParticipant.setMicrophoneEnabled(true);
                document.dispatchEvent(new Event('kr-media-state-changed'));
            } catch (error) {
                stopError = (stopError ? stopError + ' ' : '') + 'Mikrofon konnte nicht wieder eingeschaltet werden: ' + error.message;
            }
        }
        sharingBusy = false;
        updateButton();
        if (room) setStatus(stopError || 'Ton-Teilen beendet.');
    }

    async function startSharing() {
        if (sharingBusy) return;
        if (!room || !config.isHost) {
            setStatus('Die Audioverbindung ist noch nicht bereit.');
            return;
        }

        sharingBusy = true;
        updateButton();
        let stream = null;
        try {
            const deviceId = sourceSelect ? sourceSelect.value : '';
            stream = deviceId
                ? await navigator.mediaDevices.getUserMedia({
                    audio: {
                        deviceId: { exact: deviceId },
                        echoCancellation: false,
                        noiseSuppression: false,
                        autoGainControl: false,
                    },
                    video: false,
                })
                : await navigator.mediaDevices.getDisplayMedia({
                    video: true,
                    audio: {
                        echoCancellation: false,
                        noiseSuppression: false,
                        autoGainControl: false,
                    },
                });

            const audioTrack = stream.getAudioTracks()[0];
            if (!audioTrack) {
                stream.getTracks().forEach(mediaTrack => mediaTrack.stop());
                setStatus('Keine Tonspur erhalten. Wähle im Freigabedialog einen Tab mit aktiviertem „Ton teilen“.');
                return;
            }

            const participant = room.localParticipant;
            micWasEnabled = !!participant.isMicrophoneEnabled;
            if (micWasEnabled) {
                await participant.setMicrophoneEnabled(false);
                document.dispatchEvent(new Event('kr-media-state-changed'));
            }

            const LK = await loadLiveKit();
            await participant.publishTrack(audioTrack, {
                name: 'shared-audio',
                source: LK.Track.Source.Unknown,
            });
            shareStream = stream;
            shareTrack = audioTrack;
            audioTrack.addEventListener('ended', () => {
                if (shareTrack === audioTrack) stopSharing();
            }, { once: true });
            setStatus('Ton wird an alle übertragen.');
            updateButton();
        } catch (error) {
            if (stream) stream.getTracks().forEach(mediaTrack => mediaTrack.stop());
            if (micWasEnabled && room && room.localParticipant && !room.localParticipant.isMicrophoneEnabled) {
                try {
                    await room.localParticipant.setMicrophoneEnabled(true);
                    document.dispatchEvent(new Event('kr-media-state-changed'));
                } catch (restoreError) {
                    console.warn('Mikrofon konnte nach fehlgeschlagener Tonfreigabe nicht wieder eingeschaltet werden:', restoreError);
                }
            }
            micWasEnabled = false;
            setStatus('Tonfreigabe fehlgeschlagen: ' + error.message);
        } finally {
            sharingBusy = false;
            updateButton();
        }
    }

    if (button) {
        button.addEventListener('click', () => {
            if (shareTrack) stopSharing();
            else startSharing();
        });
    }
    if (sourceSelect) {
        sourceSelect.addEventListener('focus', refreshSources);
        refreshSources();
    }
    document.addEventListener('click', () => {
        if (room && typeof room.startAudio === 'function') {
            room.startAudio().catch(error => console.warn('LiveKit-Audio konnte nicht gestartet werden:', error));
        }
    });
    window.addEventListener('pagehide', () => {
        if (shareTrack) stopSharing();
        if (standaloneRoom) standaloneRoom.disconnect();
    });

    if (config.usePageRoom) {
        setStatus(room ? 'Audioverbindung bereit.' : 'Warte auf die Spielverbindung …');
        updateButton();
    } else {
        setStatus('Audioverbindung wird aufgebaut …');
        connectStandalone();
    }
})();
