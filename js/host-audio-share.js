(function () {
    const config = window.KRHostAudioShareConfig;
    if (!config) return;

    const button = document.getElementById('hmAudioBtn');
    const sourceSelect = document.getElementById('hmAudioSource');
    const status = document.getElementById('hmAudioStatus');
    const level = document.getElementById('hmAudioLevel');
    const levelFill = document.getElementById('hmAudioLevelFill');
    const levelText = document.getElementById('hmAudioLevelText');
    let room = config.usePageRoom ? (window.KRHostAudioRoom || null) : null;
    let standaloneRoom = null;
    let connecting = false;
    let sharingBusy = false;
    let shareTrack = null;
    let shareStream = null;
    let micWasEnabled = false;
    let meterContext = null;
    let meterSource = null;
    let meterAnalyser = null;
    let meterGain = null;
    let meterFrame = 0;

    function setStatus(message) {
        if (status) status.textContent = message;
    }

    function setLevel(value, message) {
        if (level) {
            level.setAttribute('aria-valuenow', String(value));
            level.setAttribute('aria-valuetext', message);
            level.classList.toggle('has-signal', value >= 6);
            level.classList.toggle('too-loud', value >= 92);
        }
        if (levelFill) levelFill.style.width = value + '%';
        if (levelText) levelText.textContent = message;
    }

    function stopMeter(message) {
        if (meterFrame) cancelAnimationFrame(meterFrame);
        meterFrame = 0;
        if (meterSource) meterSource.disconnect();
        if (meterAnalyser) meterAnalyser.disconnect();
        if (meterGain) meterGain.disconnect();
        meterSource = null;
        meterAnalyser = null;
        meterGain = null;
        const context = meterContext;
        meterContext = null;
        if (context && context.state !== 'closed') {
            context.close().catch(error => console.warn('Audiopegel-Messung konnte nicht beendet werden:', error));
        }
        setLevel(0, message || 'Pegel wird während der Tonfreigabe angezeigt.');
    }

    async function startMeter(stream) {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (!AudioContext || !level) {
            setLevel(0, 'Audiopegel-Anzeige wird von diesem Browser nicht unterstützt.');
            return;
        }

        try {
            const context = new AudioContext();
            meterContext = context;
            const source = context.createMediaStreamSource(stream);
            meterSource = source;
            const analyser = context.createAnalyser();
            meterAnalyser = analyser;
            const silentGain = context.createGain();
            meterGain = silentGain;
            analyser.fftSize = 512;
            analyser.smoothingTimeConstant = 0.7;
            silentGain.gain.value = 0;
            source.connect(analyser);
            analyser.connect(silentGain);
            silentGain.connect(context.destination);
            await context.resume();

            const samples = new Uint8Array(analyser.fftSize);
            let lastPaint = 0;
            const draw = now => {
                if (meterAnalyser !== analyser) return;
                analyser.getByteTimeDomainData(samples);
                let energy = 0;
                for (let i = 0; i < samples.length; i++) {
                    const sample = (samples[i] - 128) / 128;
                    energy += sample * sample;
                }
                const rms = Math.sqrt(energy / samples.length);
                const decibels = 20 * Math.log10(Math.max(rms, 0.00001));
                const value = Math.round(Math.max(0, Math.min(100, (decibels + 60) * (100 / 54))));
                if (now - lastPaint >= 100) {
                    const message = value >= 6
                        ? 'Pegel: ' + value + '% · Signal erkannt'
                        : 'Pegel: ' + value + '% · kein Signal';
                    setLevel(value, message);
                    lastPaint = now;
                }
                meterFrame = requestAnimationFrame(draw);
            };
            meterFrame = requestAnimationFrame(draw);
        } catch (error) {
            stopMeter('Pegelanzeige nicht verfügbar: ' + error.message);
        }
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
        stopMeter('Pegel: Tonfreigabe aus.');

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
                stopMeter('Pegel: Keine Tonspur empfangen.');
                setStatus('Keine Tonspur erhalten. Wähle im Freigabedialog einen Tab mit aktiviertem „Ton teilen“.');
                return;
            }

            await startMeter(stream);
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
            stopMeter('Pegel: Tonfreigabe nicht aktiv.');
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
