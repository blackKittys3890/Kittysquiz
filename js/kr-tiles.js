// Version 1.1
// Gemeinsame Spielerkacheln für alle Modi: Kamera oder Profilbild, Name, Kamera- und Mikro-Status und ein optionaler Zusatz (z. B. Herzen).
// Die Seite liefert nur die Spielerliste und den Zusatz. Kamera und Mikro kommen aus KRCams (kr-cams.js).
// Verwendung: KRTiles.mount({ code, myId, grid: 'players', bar: 'krBar', extra: p => Node|null, tileClass: p => 'klasse' })
//             KRTiles.setPlayers([{ id, name, avatar, current, out }, ...])
const KRTiles = (() => {
    let cfg = null;
    let list = [];
    let lastSig = '';
    let camBtn = null;
    let micBtn = null;

    function el(tag, cls, text) {
        const e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    function updateButtons() {
        if (!camBtn) return;
        camBtn.textContent = KRCams.isCamOn() ? '📷 Kamera aus' : '📷 Kamera an';
        const m = KRCams.micState();
        micBtn.textContent = (m.started && m.enabled) ? '🎤 Mikro aus' : '🎤 Mikro an';
    }

    // Seitenverhältnis an das echte Bild anpassen: Hochformat bleibt hoch, Querformat bleibt breit
    function fitRatio(video) {
        if (video._ratioSet) return;
        video._ratioSet = true;
        const setIt = () => {
            if (video.videoWidth && video.videoHeight) {
                video.style.aspectRatio = video.videoWidth + ' / ' + video.videoHeight;
            }
        };
        if (video.videoWidth) setIt();
        else video.addEventListener('loadedmetadata', setIt, { once: true });
    }

    function render() {
        if (!cfg) return;
        const grid = document.getElementById(cfg.grid);
        if (!grid) return;
        const sig = JSON.stringify([KRCams.isCamOn(), list, list.map(p => [KRCams.showsVideo(p.id), KRCams.isMicOn(p.id)])]);
        if (sig === lastSig) return;
        lastSig = sig;

        grid.innerHTML = '';
        for (const p of list) {
            const me = p.id === cfg.myId;
            const cls = ['kr-tile', me ? 'me' : '', p.current ? 'current' : '', p.out ? 'out' : '', cfg.tileClass ? cfg.tileClass(p) : '']
                .filter(Boolean).join(' ');
            const box = el('div', cls);
            const video = KRCams.createVideo(p.id, me, 'tile');
            if (video) {
                video.className = 'kr-media';
                fitRatio(video);
                box.append(video);
            } else {
                const img = el('img', 'kr-media');
                img.src = p.avatar;
                img.alt = '';
                box.append(img);
            }
            box.append(el('div', 'kr-name', p.name));
            if (cfg.extra) {
                const x = cfg.extra(p);
                if (x) box.append(x);
            }
            box.append(el('div', 'kr-status', (KRCams.showsVideo(p.id) ? '📹' : '🚫') + ' ' + (KRCams.isMicOn(p.id) ? '🎤' : '🔇')));
            grid.append(box);
        }
    }

    // Einmal pro Seite aufrufen: baut die Kamera- und Mikro-Knöpfe und verbindet mit den anderen Spielern
    function mount(options) {
        cfg = options;
        if (options.bar) {
            const bar = document.getElementById(options.bar);
            camBtn = el('button', 'btn', '📷 Kamera an');
            camBtn.type = 'button';
            micBtn = el('button', 'btn', '🎤 Mikro an');
            micBtn.type = 'button';
            camBtn.onclick = async () => {
                try { await KRCams.toggle(); }
                catch (e) { alert('Kamera konnte nicht gestartet werden: ' + e.message); }
                updateButtons();
                render();
            };
            micBtn.onclick = async () => {
                try { await KRCams.toggleMic(); }
                catch (e) { alert('Mikrofon konnte nicht gestartet werden: ' + e.message); }
                updateButtons();
                render();
            };
            bar.append(camBtn, micBtn);
        }
        KRCams.init({
            code: options.code,
            myId: options.myId,
            onUpdate: () => { updateButtons(); render(); }
        });
        updateButtons();
    }

    function setPlayers(newList) {
        list = newList || [];
        render();
    }

    return { mount, setPlayers, refresh: () => { updateButtons(); render(); } };
})();
// Version 1.1