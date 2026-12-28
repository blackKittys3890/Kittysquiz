<?php
// Version 1.4
// Gemeinsames Host-Menü, oben rechts neben der Lobby, in allen Spielmodi.
// Erwartet: $room (mit id, mode), $code, $isHost. Nur für den Host sichtbar.
if (!isset($room, $isHost, $code)) return;
$hmRoomMode = (string)($room['mode'] ?? 'points');
$hmInControlPage = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'host_control.php';
$hmUsesPageRoom = in_array($hmRoomMode, [
    'points', 'schnellmodus', 'hearts', 'last_man_standing',
    'eingestuhlt', 'dumm_drauf', 'werwolf', 'aktivitaet',
], true) && !$hmInControlPage;
?>
<script>
window.KRMediaPreferences = (function (code, userId) {
    const key = name => 'kr_media:' + encodeURIComponent(code) + ':' + encodeURIComponent(userId) + ':' + name;
    return {
        get: name => {
            try {
                if (localStorage.getItem(key(name)) === '1') return true;
            } catch (error) {
                console.warn('Dauerhafte Medieneinstellung konnte nicht gelesen werden.', error);
            }
            try { return sessionStorage.getItem(name) === '1'; }
            catch (error) {
                console.warn('Tab-Medieneinstellung konnte nicht gelesen werden.', error);
                return false;
            }
        },
        set: (name, enabled) => {
            try {
                if (enabled) localStorage.setItem(key(name), '1');
                else localStorage.removeItem(key(name));
            } catch (error) {
                console.warn('Medieneinstellung konnte nicht gespeichert werden.', error);
            }
            try {
                if (enabled) sessionStorage.setItem(name, '1');
                else sessionStorage.removeItem(name);
            } catch (error) {
                console.warn('Medieneinstellung konnte nicht für diesen Tab gespeichert werden.', error);
            }
        }
    };
})(<?= json_encode((string)$code) ?>, <?= json_encode((string)($_SESSION['discord_user']['id'] ?? '')) ?>);
window.KRHostAudioShareConfig = {
    code: <?= json_encode((string)$code) ?>,
    isHost: <?= $isHost ? 'true' : 'false' ?>,
    usePageRoom: <?= $hmUsesPageRoom ? 'true' : 'false' ?>
};
</script>
<script src="/js/host-audio-share.js?v=2" defer></script>
<?php
if (($_GET['host_display'] ?? '') === '1') {
    ?>
    <script>
    (function () {
        const nativeFetch = window.fetch.bind(window);
        window.fetch = function (input, init) {
            const source = input instanceof Request ? input.url : input;
            const url = new URL(source, window.location.href);
            if (url.origin === window.location.origin && url.pathname.includes('/modes/')) {
                url.searchParams.set('host_display', '1');
                input = input instanceof Request ? new Request(url.href, input) : url.href;
            }
            return nativeFetch(input, init);
        };
    })();
    </script>
    <?php
    return;
}
if (!$isHost) return;
require_once __DIR__ . '/host_settings_lib.php';
require_once dirname(__DIR__) . '/i18n.php';
require_once dirname(__DIR__) . '/dev_panel_lib.php';

$hmRoomId   = (int)$room['id'];
$hmCurrent  = $hmRoomMode;
$hmCode     = htmlspecialchars($code, ENT_QUOTES);
$hmApi      = '/modes/host_settings_api.php?code=' . urlencode($code);
$hmSaved    = hs_load($hmRoomId);
$hmModes    = hs_mode_options();
$hmOnBoard  = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'board.php';
$hmMM       = basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'montagsmaler';
$hmMmApi    = '/modes/montagsmaler/mm_api.php?code=' . urlencode($code);
$hmDefs     = hs_defs();
$hmIsOwner  = (string)$room['host_id'] === (string)($_SESSION['discord_user']['id'] ?? '');
$hmControlFrame = ($_GET['host_control_frame'] ?? '') === '1';
$hmDevPanel = dev_panel($code, $_SERVER['REQUEST_URI'] ?? '/');

// Eine Zeile mit Eingabe, Wirkung und Speichern-Knopf
$hmRow = function (string $key, array $def) use ($hmSaved) {
    $row   = $hmSaved[$key] ?? ['sval' => null, 'pval' => null];
    $shown = $row['sval'];
    $pend  = $row['pval'];
    $label = htmlspecialchars($def['label']) . ($def['unit'] !== '' ? ' (' . htmlspecialchars($def['unit']) . ')' : '');
    $pendText = '';
    if ($pend !== null) {
        $wert = isset($def['choices']) ? htmlspecialchars($def['choices'][$pend] ?? '') : (int)$pend;
        $pendText = t('hm.vorgemerkt', ['wert' => $wert]);
    }
    ?>
    <div class="hm-row" data-hs-row>
        <label for="hs_<?= $key ?>"><?= $label ?></label>
        <?php if (isset($def['choices'])): ?>
            <select id="hs_<?= $key ?>" data-hs-input>
                <?php foreach ($def['choices'] as $v => $text): ?>
                    <option value="<?= $v ?>" <?= (int)($shown ?? array_key_first($def['choices'])) === $v ? 'selected' : '' ?>><?= htmlspecialchars($text) ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <input type="number" id="hs_<?= $key ?>" data-hs-input min="<?= $def['min'] ?>" max="<?= $def['max'] ?>" value="<?= $shown ?? '' ?>" placeholder="<?= htmlspecialchars(t('hm.standard')) ?>">
        <?php endif; ?>
        <select data-hs-wirkung>
            <option value="sofort"><?= t('hm.sofort') ?></option>
            <option value="runde"><?= t('hm.naechste') ?></option>
        </select>
        <button type="button" data-hs-save="<?= $key ?>"><?= t('hm.speichern') ?></button>
        <div class="hm-status" data-hs-status><?= $pendText ?></div>
    </div>
    <?php
};
?>
<style>
    .hm-open { position: fixed; top: 10px; right: 125px; z-index: 1000; padding: 8px 14px; border-radius: 10px; background: rgba(20, 10, 40, 0.95); border: 2px solid #f5a623; color: #fff; font-weight: bold; font-family: system-ui, sans-serif; cursor: pointer; box-shadow: 0 4px 15px rgba(0,0,0,0.5); }
    .hm-open:hover { background: #3b2a6b; }
    .hm-overlay { display: none; position: fixed; inset: 0; z-index: 2000; background: rgba(0,0,0,0.6); align-items: center; justify-content: center; padding: 16px; font-family: system-ui, sans-serif; }
    .hm-box { width: 100%; max-width: 560px; max-height: 90vh; overflow-y: auto; background: #1d1233; border: 2px solid #7b2ff7; border-radius: 14px; padding: 18px 20px; color: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.6); }
    .hm-box h3 { margin: 0 0 12px; }
    .hm-sec { border-top: 1px solid #3b2a6b; padding: 12px 0; }
    .hm-sec h4 { margin: 0 0 8px; color: #f5a623; }
    .hm-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 6px 0; }
    .hm-row label { flex: 1 1 200px; }
    .hm-row input[type=number] { width: 90px; padding: 6px; border-radius: 6px; border: none; }
    .hm-row select, .hm-row button, .hm-sec select { padding: 6px 10px; border-radius: 6px; border: none; background: #3b2a6b; color: #fff; font-weight: bold; cursor: pointer; }
    .hm-hint { font-size: 13px; color: #bcb3d6; }
    .hm-status { font-size: 13px; color: #8ef59a; min-height: 16px; width: 100%; }
    .hm-close { margin-top: 10px; width: 100%; }
    .hm-dev-panel { display: grid; gap: 8px; font-size: 13px; }
    .hm-dev-toggle, .hm-dev-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .hm-dev-toggle form, .hm-dev-row form { margin: 0; }
    .hm-dev-toggle button, .hm-dev-row button { padding: 5px 9px; border: 0; border-radius: 6px; background: #444; color: #fff; font-weight: 700; cursor: pointer; }
    .hm-dev-toggle button.is-on { background: #15803d; }
    .hm-dev-row button.is-remove { background: #b91c1c; }
    .hm-dev-list { display: grid; gap: 6px; max-height: 28vh; overflow-y: auto; }
    .hm-dev-row > span { min-width: 0; overflow-wrap: anywhere; }
    .hm-dev-message { color: #bcb3d6; }
    .hm-audio-row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .hm-audio-row select { flex: 1 1 220px; min-width: 0; }
    .hm-audio-row button.is-on { background: #15803d; }
    .hm-audio-status { min-height: 18px; margin-top: 6px; }
    .hm-audio-level { display: grid; grid-template-columns: minmax(100px, 1fr) minmax(150px, auto); align-items: center; gap: 8px; margin-top: 8px; color: #bcb3d6; font-size: 12px; }
    .hm-audio-meter { height: 10px; overflow: hidden; border-radius: 999px; background: #29233a; }
    .hm-audio-meter-fill { display: block; width: 0; height: 100%; background: #777; transition: width 100ms linear, background-color 100ms linear; }
    .hm-audio-level.has-signal .hm-audio-meter-fill { background: #34d399; }
    .hm-audio-level.too-loud .hm-audio-meter-fill { background: #ef4444; }
</style>

<button class="hm-open" id="hmOpen" type="button"><?= t('hm.oeffnen') ?></button>
<?php if (!$hmControlFrame): ?>
<button class="hm-open" id="hmControlOpen" type="button" style="right: 290px"><?= t('hm.steuerseite') ?></button>
<?php endif; ?>

<div class="hm-overlay" id="hmOverlay">
    <div class="hm-box">
        <h3><?= htmlspecialchars(t('hm.titel', ['code' => $code])) ?></h3>

        <?php if ($hmIsOwner): ?>
        <div class="hm-sec">
            <h4><?= t('hm.weitere_hosts') ?></h4>
            <div class="hm-row">
                <select id="hmHostPlayer" aria-label="<?= htmlspecialchars(t('hm.mitspieler_auswaehlen')) ?>">
                    <option value=""><?= t('hm.mitspieler_auswaehlen') ?></option>
                </select>
                <button type="button" id="hmHostAdd"><?= t('hm.host_hinzufuegen') ?></button>
            </div>
            <div id="hmHostList" class="hm-hint"></div>
            <div class="hm-hint" id="hmHostStatus"><?= t('hm.host_hinweis') ?></div>
        </div>
        <?php endif; ?>

        <div class="hm-sec">
            <h4><?= t('hm.modus') ?></h4>
            <div class="hm-row">
                <select id="hmModeSel">
                    <?php foreach ($hmModes as $key => $label): ?>
                        <option value="<?= htmlspecialchars($key) ?>" <?= $key === $hmCurrent ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" id="hmModeBtn"><?= t('hm.modus_knopf') ?></button>
            </div>
        </div>

        <div class="hm-sec">
            <h4><?= t('hm.spieler') ?></h4>
            <?php if ($hmOnBoard): ?>
                <div class="hm-row">
                    <button type="button" id="hmTeamsBtn"><?= t('hm.teams_oeffnen') ?></button>
                </div>
            <?php elseif ($hmMM): ?>
                <div id="hmMmTeams"></div>
                <div class="hm-row">
                    <button type="button" id="hmMmTeamAdd"><?= t('hm.mm_team_add') ?></button>
                </div>
                <div class="hm-hint"><?= t('hm.mm_spieler') ?></div>
                <div id="hmMmSpieler"></div>
                <div class="hm-hint" id="hmMmStatus"></div>
            <?php else: ?>
                <div class="hm-hint"><?= t('hm.nur_board') ?></div>
                <div class="hm-row">
                    <button type="button" id="hmBoardBtn"><?= t('hm.zum_board') ?></button>
                </div>
            <?php endif; ?>
        </div>

        <div class="hm-sec">
            <h4><?= t('hm.runden') ?></h4>
            <div class="hm-hint"><?= t('hm.runden_hinweis') ?></div>
            <?php foreach (['zeit_frage', 'startleben', 'startjoker', 'runden'] as $key) $hmRow($key, $hmDefs[$key]); ?>
        </div>

        <div class="hm-sec">
            <h4><?= t('hm.optionen') ?></h4>
            <div class="hm-hint"><?= t('hm.optionen_hinweis') ?></div>
            <?php foreach (['sechs_modus', 'nacht_modus'] as $key) $hmRow($key, $hmDefs[$key]); ?>
        </div>

        <div class="hm-sec">
            <h4>Ton für alle teilen</h4>
            <div class="hm-hint">Wähle eine Audioquelle oder starte die Tab-/Systemton-Freigabe. Beim Teilen eines Tabs muss im Browser-Fenster „Ton teilen“ aktiviert sein.</div>
            <div class="hm-audio-row">
                <select id="hmAudioSource" aria-label="Audioquelle">
                    <option value="">Tab-/Systemton (beim Start auswählen)</option>
                </select>
                <button type="button" id="hmAudioBtn" disabled>🔊 Ton für alle teilen</button>
            </div>
            <div class="hm-hint hm-audio-status" id="hmAudioStatus" role="status" aria-live="polite"></div>
            <div class="hm-audio-level" id="hmAudioLevel" role="meter" aria-label="Audiopegel" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-valuetext="Pegel wird während der Tonfreigabe angezeigt">
                <span class="hm-audio-meter" aria-hidden="true"><span class="hm-audio-meter-fill" id="hmAudioLevelFill"></span></span>
                <span id="hmAudioLevelText">Pegel erscheint während der Tonfreigabe.</span>
            </div>
        </div>

        <?php if ($hmDevPanel !== ''): ?>
        <div class="hm-sec">
            <h4>Developer</h4>
            <?= $hmDevPanel ?>
        </div>
        <?php endif; ?>

        <button type="button" class="hm-close" id="hmClose"><?= t('hm.schliessen') ?></button>
    </div>
</div>

<script>
(function () {
    const ov = document.getElementById('hmOverlay');
    const api = <?= json_encode($hmApi) ?>;
    const current = <?= json_encode($hmCurrent) ?>;
    const inControlPage = <?= $hmInControlPage ? 'true' : 'false' ?>;
    const roomCode = <?= json_encode($code) ?>;
    const TX = <?= json_encode(t_gruppe('hm.')) ?>;

    async function post(data) {
        const fd = new FormData();
        for (const k in data) fd.append(k, data[k]);
        const r = await fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' });
        return r.json();
    }

    document.getElementById('hmOpen').addEventListener('click', () => ov.style.display = 'flex');
    const controlOpen = document.getElementById('hmControlOpen');
    if (controlOpen) controlOpen.addEventListener('click', () => {
        window.open('/modes/host_control.php?code=' + encodeURIComponent(<?= json_encode($code) ?>), '_blank', 'noopener');
        const display = new URL(window.location.href);
        display.searchParams.set('host_display', '1');
        window.location.href = display.toString();
    });
    document.getElementById('hmClose').addEventListener('click', () => ov.style.display = 'none');
    ov.addEventListener('click', (e) => { if (e.target === ov) ov.style.display = 'none'; });

    const hostPlayer = document.getElementById('hmHostPlayer');
    if (hostPlayer) {
        const hostList = document.getElementById('hmHostList');
        const hostStatus = document.getElementById('hmHostStatus');
        async function loadHosts() {
            const res = await post({ action: 'list_hosts' });
            if (!res.ok) {
                hostStatus.textContent = res.error || TX.fehler;
                return;
            }
            hostPlayer.replaceChildren(new Option(<?= json_encode(t('hm.mitspieler_auswaehlen')) ?>, ''));
            res.players.forEach(p => hostPlayer.append(new Option(p.username, p.discord_id)));
            hostList.replaceChildren();
            res.hosts.forEach(h => {
                const row = document.createElement('div');
                row.className = 'hm-row';
                const name = document.createElement('span');
                name.textContent = h.username || h.discord_id;
                name.style.flex = '1';
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.textContent = <?= json_encode(t('hm.host_entfernen')) ?>;
                remove.addEventListener('click', async () => {
                    const result = await post({ action: 'remove_host', discord_id: h.discord_id });
                    if (!result.ok) hostStatus.textContent = result.error || TX.fehler;
                    else loadHosts();
                });
                row.append(name, remove);
                hostList.append(row);
            });
            hostStatus.textContent = <?= json_encode(t('hm.host_hinweis')) ?>;
        }
        document.getElementById('hmHostAdd').addEventListener('click', async () => {
            if (!hostPlayer.value) return;
            const res = await post({ action: 'add_host', discord_id: hostPlayer.value });
            if (!res.ok) hostStatus.textContent = res.error || TX.fehler;
            else loadHosts();
        });
        document.getElementById('hmOpen').addEventListener('click', loadHosts);
    }

    document.querySelectorAll('[data-hs-save]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const row = btn.closest('[data-hs-row]');
            const value = row.querySelector('[data-hs-input]').value;
            const wirkung = row.querySelector('[data-hs-wirkung]').value;
            const status = row.querySelector('[data-hs-status]');
            const res = await post({ action: 'save_setting', skey: btn.dataset.hsSave, value, wirkung });
            status.textContent = res.ok ? res.text : (res.error || TX.fehler);
        });
    });

    const modeSel = document.getElementById('hmModeSel');
    document.getElementById('hmModeBtn').addEventListener('click', async () => {
        if (modeSel.value === current) return;
        const name = modeSel.options[modeSel.selectedIndex].text;
        if (!confirm(TX.bestaetigen_modus.replace('{name}', name))) return;
        const res = await post({ action: 'switch_mode', switch_mode: modeSel.value });
        if (res.ok) window.location.href = inControlPage ? '/modes/host_control.php?code=' + encodeURIComponent(roomCode) : res.redirect;
        else alert(res.error || TX.fehler);
    });

    const teams = document.getElementById('hmTeamsBtn');
    if (teams) teams.addEventListener('click', () => {
        ov.style.display = 'none';
        document.dispatchEvent(new Event('kr-open-host-menu'));
    });

    // Montagsmaler: Teams und Spieler direkt im Host-Menü
    if (<?= $hmMM ? 'true' : 'false' ?>) {
        const mmApi = <?= json_encode($hmMmApi) ?>;
        const mmTx = { loeschen: <?= json_encode(t('hm.mm_loeschen')) ?>, kein: <?= json_encode(t('hm.mm_kein_team')) ?>, fehler: <?= json_encode(t('hm.mm_fehler')) ?> };
        const mmStatus = document.getElementById('hmMmStatus');
        const mmPost = async (action, data = {}) => {
            const r = await fetch(mmApi + '&action=' + action, { method: 'POST', body: new URLSearchParams(data) });
            return r.json();
        };
        const mmEl = (tag, text) => { const e = document.createElement(tag); if (text !== undefined) e.textContent = text; return e; };
        async function mmLaden() {
            const r = await fetch(mmApi + '&action=state', { cache: 'no-store' });
            const s = await r.json();
            if (!s.ok) return;
            const teamBox = document.getElementById('hmMmTeams');
            teamBox.innerHTML = '';
            s.teams.forEach(t => {
                const zeile = mmEl('div'); zeile.className = 'hm-row';
                const name = mmEl('span', t.name + ' (' + t.points + ')');
                name.style.flex = '1';
                const del = mmEl('button', mmTx.loeschen); del.type = 'button';
                del.addEventListener('click', async () => {
                    const j = await mmPost('team_loeschen', { team_id: t.id });
                    if (!j.ok) mmStatus.textContent = mmTx.fehler; else mmLaden();
                });
                zeile.append(name, del);
                teamBox.append(zeile);
            });
            const spBox = document.getElementById('hmMmSpieler');
            spBox.innerHTML = '';
            s.spieler.forEach(sp => {
                const zeile = mmEl('div'); zeile.className = 'hm-row';
                const name = mmEl('span', sp.name); name.style.flex = '1';
                const sel = mmEl('select');
                sel.append(new Option(mmTx.kein, '0', false, !sp.team));
                s.teams.forEach(t => sel.append(new Option(t.name, String(t.id), false, sp.team === t.id)));
                sel.addEventListener('change', async () => {
                    const j = await mmPost('team_setzen', { discord_id: sp.id, team_id: sel.value });
                    if (!j.ok) mmStatus.textContent = mmTx.fehler; else mmLaden();
                });
                zeile.append(name, sel);
                spBox.append(zeile);
            });
            mmStatus.textContent = '';
        }
        document.getElementById('hmMmTeamAdd').addEventListener('click', async () => {
            const j = await mmPost('team_add');
            if (!j.ok) mmStatus.textContent = mmTx.fehler; else mmLaden();
        });
        document.getElementById('hmOpen').addEventListener('click', mmLaden);
    }

    const boardBtn = document.getElementById('hmBoardBtn');
    if (boardBtn) boardBtn.addEventListener('click', async () => {
        if (!confirm(TX.bestaetigen_board)) return;
        const res = await post({ action: 'switch_mode', switch_mode: 'points' });
        if (res.ok) window.location.href = inControlPage ? '/modes/host_control.php?code=' + encodeURIComponent(roomCode) : res.redirect;
        else alert(res.error || TX.fehler);
    });
})();
</script>
