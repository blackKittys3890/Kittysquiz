<?php
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// modus_auswahl.php
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/modes/host_settings_lib.php';
require_once __DIR__ . '/mode_release_lib.php';
if (!isset($room) || !isset($isHost) || !$isHost) return;

$code = $room['code'] ?? strtoupper($_GET['code'] ?? '');
$currentMode = $room['mode'] ?? 'points';

// Wenn das Formular abgeschickt wurde, direkt weiterleiten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = $_POST['switch_mode'];
    $gesperrt = mode_release_restzeit($newMode) !== null && !mode_vorab_erlaubt($newMode);
    if (!$gesperrt && in_array($newMode, array_keys(hs_mode_urls()), true)) {
        $upd = db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?');
        $upd->execute([$newMode, $code]);
        if ($newMode === 'schnellmodus') { db()->prepare('UPDATE kr_rooms SET board_round = 1 WHERE code = ?')->execute([$code]); }

        $ziel = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'host_control.php'
            ? '/modes/host_control.php?code=' . urlencode($code)
            : hs_mode_urls()[$newMode] . '?code=' . urlencode($code);
        if (!headers_sent()) {
            header('Location: ' . $ziel);
            exit;
        }
        // Seite hat schon HTML ausgegeben: Header würde ignoriert, daher per JavaScript weiterleiten
        echo '<script>window.location.href = ' . json_encode($ziel) . ';</script>';
        exit;
    }
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

// Alle Modi als Kacheln: Schlüssel => Anzeigename
$modi = [
    'points' => t('modus.punkte'),
    'hearts' => 'Der Dümmste Fliegt',
    'last_man_standing' => 'Last Man Standing',
    'eingestuhlt' => 'Eingeschult',
    'schnellmodus' => t('modus.schnell'),
    'dumm_drauf' => 'Hau drauf',
    'werwolf' => 'Werwolf',
    'stadt_land_fluss' => 'Stadt Land Fluss',
    'montagsmaler' => 'Montagsmaler',
    'aktivitaet' => 'Activity-Raum',
    'higher_lower' => t('modus.hoeher'),
    'wuerde_eher' => 'Wer würde eher…?',
    'zwei_wahrheiten' => '2 Wahrheiten, 1 Lüge',
    'kategorien_bombe' => 'Kategorien-Bombe',
    'imposter' => 'Imposter-Wortspiel',
    'stadt_land_luege' => 'Stadt, Land, Lüge',
    'schaetz_imposter' => 'Schätz-Imposter',
    'meinungs_imposter' => 'Meinungs-Imposter',
    'emoji_erklaerer' => 'Emoji-Erklärer',
    'stille_post' => 'Stille Post Extrem',
    'speed_kopie' => 'Speed-Kopie',
    'codenames' => 'Codenames',
];

// Admin-Uploads haben Vorrang vor den eingebauten Standard-Covern.
function modus_bild(string $key): ?string {
    if (!preg_match('/^[a-z0-9_]+$/', $key)) return null;
    foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
        $hochgeladen = __DIR__ . '/uploads/mode_covers/' . $key . '.' . $ext;
        if (is_file($hochgeladen)) {
            return '/uploads/mode_covers/' . $key . '.' . $ext . '?v=' . (int)filemtime($hochgeladen);
        }
        $datei = __DIR__ . '/assets/modes/' . $key . '.' . $ext;
        if (is_file($datei)) return '/assets/modes/' . $key . '.' . $ext . '?v=' . (int)filemtime($datei);
    }
    return null;
}

$kacheln = [];
$istAdmin = mode_vorab_erlaubt();
foreach ($modi as $key => $name) {
    if (!mode_selectable($key)) continue;
    $rest = mode_release_restzeit($key);
    $kacheln[] = [
        'key' => $key,
        'name' => $name,
        'bild' => modus_bild($key),
        'test' => !mode_enabled($key),
        'aktuell' => $currentMode === $key,
        'gesperrt' => $rest !== null && !$istAdmin,
        'rest' => $rest,
    ];
}
$aktuellName = $modi[$currentMode] ?? $modi['points'];
?>

<style>
    .mode-switch-box {
        position: fixed;
        top: 10px;
        left: 10px;
        z-index: 1000;
        background: rgba(20, 10, 40, 0.95);
        padding: 8px 12px;
        border-radius: 10px;
        border: 2px solid #7b2ff7;
        box-shadow: 0 4px 15px rgba(0,0,0,0.5);
        display: flex;
        align-items: center;
        gap: 8px;
        font-family: system-ui, sans-serif;
    }
    .mode-switch-box button.mode-open {
        padding: 6px 12px;
        border-radius: 6px;
        border: none;
        background: #3b2a6b;
        color: #fff;
        font-weight: bold;
        cursor: pointer;
        font-family: inherit;
    }
    .mode-overlay {
        position: fixed;
        inset: 0;
        z-index: 2000;
        background: rgba(5, 2, 12, 0.78);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
        font-family: system-ui, sans-serif;
    }
    .mode-overlay.offen { display: flex; }
    .mode-panel {
        background: rgba(20, 10, 40, 0.98);
        border: 2px solid #7b2ff7;
        border-radius: 14px;
        padding: 18px;
        width: min(960px, 100%);
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 10px 40px rgba(0,0,0,0.6);
    }
    .mode-panel-kopf {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 14px;
        color: #fff;
    }
    .mode-panel-kopf h2 { margin: 0; font-size: 1.2rem; }
    .mode-schliessen {
        background: #3b2a6b;
        color: #fff;
        border: none;
        border-radius: 8px;
        padding: 6px 12px;
        cursor: pointer;
        font-weight: bold;
    }
    .mode-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
        gap: 12px;
    }
    .mode-kachel {
        position: relative;
        min-height: 110px;
        border-radius: 12px;
        border: 2px solid rgba(255,255,255,0.15);
        background: linear-gradient(135deg, #5b2bb5, #2a1a52);
        background-size: cover;
        background-position: center;
        color: #fff;
        cursor: pointer;
        padding: 0;
        overflow: hidden;
        font-family: inherit;
        text-align: left;
    }
    .mode-kachel:hover, .mode-kachel:focus-visible { border-color: #c79bff; transform: translateY(-2px); }
    .mode-kachel .etikett {
        position: absolute;
        left: 0; right: 0; bottom: 0;
        padding: 8px 10px;
        background: linear-gradient(transparent, rgba(0,0,0,0.85));
        font-weight: bold;
        font-size: 0.95rem;
    }
    .mode-kachel .abzeichen {
        position: absolute;
        top: 6px; right: 6px;
        background: rgba(0,0,0,0.6);
        border-radius: 6px;
        padding: 2px 6px;
        font-size: 0.75rem;
    }
    .mode-kachel.aktuell { border-color: #ffd166; box-shadow: 0 0 0 2px rgba(255,209,102,0.4); }
    .mode-kachel.gesperrt { opacity: .55; filter: grayscale(.6); cursor: not-allowed; transform: none; }
    .mode-kachel .schloss { position: absolute; top: 40%; left: 50%; transform: translate(-50%, -50%); font-size: 30px; }
    .mode-kachel .countdown { position: absolute; left: 0; right: 0; bottom: 30px; text-align: center; font-size: 12px; font-weight: bold; color: #fff; background: rgba(0,0,0,.65); padding: 2px 4px; }
</style>

<form method="POST" class="mode-switch-box<?= basename($_SERVER['SCRIPT_NAME'] ?? '') === 'host_control.php' ? ' host-control-mode' : '' ?>" id="modeForm">
    <span style="font-size:14px; color:#fff;"><?= htmlspecialchars(t('modus.label')) ?></span>
    <input type="hidden" name="switch_mode" id="modeWert" value="">
    <button type="button" class="mode-open" id="modeOeffnen" aria-haspopup="dialog" aria-controls="modeOverlay">
        <?= htmlspecialchars($aktuellName) ?> ▾
    </button>
</form>

<div class="mode-overlay" id="modeOverlay" role="dialog" aria-modal="true" aria-labelledby="modeTitel">
    <div class="mode-panel">
        <div class="mode-panel-kopf">
            <h2 id="modeTitel"><?= htmlspecialchars(t('modus.label')) ?></h2>
            <button type="button" class="mode-schliessen" id="modeSchliessen">✕</button>
        </div>
        <div class="mode-grid">
            <?php foreach ($kacheln as $k):
                $stil = $k['bild'] ? "background-image:url('" . htmlspecialchars($k['bild'], ENT_QUOTES) . "')" : '';
            ?>
            <button type="button"
                class="mode-kachel<?= $k['aktuell'] ? ' aktuell' : '' ?><?= $k['gesperrt'] ? ' gesperrt' : '' ?>"
                data-mode="<?= htmlspecialchars($k['key'], ENT_QUOTES) ?>"
                data-name="<?= htmlspecialchars($k['name'], ENT_QUOTES) ?>"
                <?= $k['gesperrt'] ? 'disabled' : '' ?>
                style="<?= $stil ?>">
                <?php if ($k['gesperrt']): ?>
                    <span class="schloss">🔒</span>
                    <span class="countdown" data-rest="<?= (int)$k['rest'] ?>"></span>
                <?php endif; ?>
                <?php if ($k['aktuell']): ?><span class="abzeichen">✓</span><?php endif; ?>
                <?php if ($k['test']): ?><span class="abzeichen" style="right:auto; left:6px;"><?= htmlspecialchars(t('modus.test')) ?></span><?php endif; ?>
                <span class="etikett"><?= htmlspecialchars($k['name']) ?></span>
            </button>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const overlay = document.getElementById('modeOverlay');
    const oeffnen = document.getElementById('modeOeffnen');
    const schliessen = document.getElementById('modeSchliessen');
    const form = document.getElementById('modeForm');
    const wert = document.getElementById('modeWert');
    if (!overlay || !oeffnen) return;

    const oeffne = () => { overlay.classList.add('offen'); };
    const zu = () => { overlay.classList.remove('offen'); };

    oeffnen.addEventListener('click', oeffne);
    schliessen.addEventListener('click', zu);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) zu(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') zu(); });

    const countdownText = (sek) => {
        const t = Math.max(0, Math.floor(sek));
        const tage = Math.floor(t / 86400);
        const std = String(Math.floor((t % 86400) / 3600)).padStart(2, '0');
        const min = String(Math.floor((t % 3600) / 60)).padStart(2, '0');
        const s = String(t % 60).padStart(2, '0');
        const kommt = <?= json_encode(kr_lang() === 'en' ? 'Coming in' : 'Kommt in') ?>;
        return kommt + ' ' + (tage > 0 ? tage + 'd ' : '') + std + ':' + min + ':' + s;
    };
    const countdowns = [...overlay.querySelectorAll('.countdown')];
    const starteCountdown = () => {
        countdowns.forEach((el) => { el.textContent = countdownText(Number(el.dataset.rest)); el.dataset.rest = Number(el.dataset.rest) - 1; });
        if (countdowns.some((el) => Number(el.dataset.rest) < 0)) location.reload();
    };
    if (countdowns.length) { starteCountdown(); setInterval(starteCountdown, 1000); }

    overlay.querySelectorAll('.mode-kachel').forEach((kachel) => {
        kachel.addEventListener('click', () => {
            const name = kachel.dataset.name;
            if (kachel.dataset.mode === '<?= htmlspecialchars($currentMode, ENT_QUOTES) ?>') { zu(); return; }
            if (confirm(<?= json_encode(t('modus.bestaetigen')) ?>.replace('{name}', name))) {
                wert.value = kachel.dataset.mode;
                form.submit();
            }
        });
    });
});
</script>
