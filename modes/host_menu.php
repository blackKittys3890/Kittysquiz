<?php
// Version 1.1
// Gemeinsames Host-Menü, oben rechts neben der Lobby, in allen Spielmodi.
// Erwartet: $room (mit id, mode), $code, $isHost. Nur für den Host sichtbar.
if (!isset($room, $isHost, $code) || !$isHost) return;
require_once __DIR__ . '/host_settings_lib.php';

$hmRoomId   = (int)$room['id'];
$hmCurrent  = $room['mode'] ?? 'points';
$hmCode     = htmlspecialchars($code, ENT_QUOTES);
$hmApi      = '/modes/host_settings_api.php?code=' . urlencode($code);
$hmSaved    = hs_load($hmRoomId);
$hmModes    = hs_mode_options();
$hmOnBoard  = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'board.php';
$hmDefs     = hs_defs();

// Eine Zeile mit Eingabe, Wirkung und Speichern-Knopf
$hmRow = function (string $key, array $def) use ($hmSaved) {
    $row   = $hmSaved[$key] ?? ['sval' => null, 'pval' => null];
    $shown = $row['sval'];
    $pend  = $row['pval'];
    $label = htmlspecialchars($def['label']) . ($def['unit'] !== '' ? ' (' . htmlspecialchars($def['unit']) . ')' : '');
    $pendText = '';
    if ($pend !== null) {
        $pendText = 'Vorgemerkt: ' . (isset($def['choices']) ? htmlspecialchars($def['choices'][$pend] ?? '') : (int)$pend) . ' (ab nächster Runde)';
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
            <input type="number" id="hs_<?= $key ?>" data-hs-input min="<?= $def['min'] ?>" max="<?= $def['max'] ?>" value="<?= $shown ?? '' ?>" placeholder="Standard">
        <?php endif; ?>
        <select data-hs-wirkung>
            <option value="sofort">sofort</option>
            <option value="runde">ab nächster Runde</option>
        </select>
        <button type="button" data-hs-save="<?= $key ?>">Speichern</button>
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
</style>

<button class="hm-open" id="hmOpen" type="button">☰ Host-Menü</button>

<div class="hm-overlay" id="hmOverlay">
    <div class="hm-box">
        <h3>Host-Menü – Raum <?= $hmCode ?></h3>

        <div class="hm-sec">
            <h4>Modus wechseln</h4>
            <div class="hm-row">
                <select id="hmModeSel">
                    <?php foreach ($hmModes as $key => $label): ?>
                        <option value="<?= htmlspecialchars($key) ?>" <?= $key === $hmCurrent ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" id="hmModeBtn">Wechseln</button>
            </div>
        </div>

        <div class="hm-sec">
            <h4>Spieler, Teams, Punkte</h4>
            <?php if ($hmOnBoard): ?>
                <div class="hm-row">
                    <button type="button" id="hmTeamsBtn">Teams und Punkte öffnen</button>
                </div>
            <?php else: ?>
                <div class="hm-hint">Teams und Punkte werden im Punkte-Board verwaltet.</div>
                <div class="hm-row">
                    <button type="button" id="hmBoardBtn">Zum Punkte-Board wechseln</button>
                </div>
            <?php endif; ?>
        </div>

        <div class="hm-sec">
            <h4>Runden-Regeln</h4>
            <div class="hm-hint">Wähle je Einstellung, ob sie sofort oder erst ab der nächsten Runde gilt.</div>
            <?php foreach (['zeit_frage', 'startleben', 'startjoker', 'runden'] as $key) $hmRow($key, $hmDefs[$key]); ?>
        </div>

        <div class="hm-sec">
            <h4>Modus-Optionen</h4>
            <div class="hm-hint">Wirken nur im jeweiligen Modus.</div>
            <?php foreach (['sechs_modus', 'nacht_modus'] as $key) $hmRow($key, $hmDefs[$key]); ?>
        </div>

        <button type="button" class="hm-close" id="hmClose">Schließen</button>
    </div>
</div>

<script>
(function () {
    const ov = document.getElementById('hmOverlay');
    const api = <?= json_encode($hmApi) ?>;
    const current = <?= json_encode($hmCurrent) ?>;

    async function post(data) {
        const fd = new FormData();
        for (const k in data) fd.append(k, data[k]);
        const r = await fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' });
        return r.json();
    }

    document.getElementById('hmOpen').addEventListener('click', () => ov.style.display = 'flex');
    document.getElementById('hmClose').addEventListener('click', () => ov.style.display = 'none');
    ov.addEventListener('click', (e) => { if (e.target === ov) ov.style.display = 'none'; });

    document.querySelectorAll('[data-hs-save]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const row = btn.closest('[data-hs-row]');
            const value = row.querySelector('[data-hs-input]').value;
            const wirkung = row.querySelector('[data-hs-wirkung]').value;
            const status = row.querySelector('[data-hs-status]');
            const res = await post({ action: 'save_setting', skey: btn.dataset.hsSave, value, wirkung });
            status.textContent = res.ok ? res.text : (res.error || 'Fehler beim Speichern');
        });
    });

    const modeSel = document.getElementById('hmModeSel');
    document.getElementById('hmModeBtn').addEventListener('click', async () => {
        if (modeSel.value === current) return;
        const name = modeSel.options[modeSel.selectedIndex].text;
        if (!confirm('Wirklich in den Modus "' + name + '" wechseln? Das aktuelle Spiel wird verlassen.')) return;
        const res = await post({ action: 'switch_mode', switch_mode: modeSel.value });
        if (res.ok) window.location.href = res.redirect; else alert(res.error || 'Fehler beim Wechseln');
    });

    const teams = document.getElementById('hmTeamsBtn');
    if (teams) teams.addEventListener('click', () => {
        ov.style.display = 'none';
        document.dispatchEvent(new Event('kr-open-host-menu'));
    });

    const boardBtn = document.getElementById('hmBoardBtn');
    if (boardBtn) boardBtn.addEventListener('click', async () => {
        if (!confirm('Wirklich in den Modus "Punkte-Board" wechseln? Das aktuelle Spiel wird verlassen.')) return;
        const res = await post({ action: 'switch_mode', switch_mode: 'points' });
        if (res.ok) window.location.href = res.redirect; else alert(res.error || 'Fehler beim Wechseln');
    });
})();
</script>
