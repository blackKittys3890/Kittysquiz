<?php
// Version 1.18
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// modus_auswahl.php
require_once __DIR__ . '/i18n.php';
if (!isset($room) || !isset($isHost) || !$isHost) return;

$code = $room['code'] ?? strtoupper($_GET['code'] ?? '');
$currentMode = $room['mode'] ?? 'points';

// Wenn das Formular abgeschickt wurde, direkt weiterleiten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = $_POST['switch_mode'];
    if (in_array($newMode, ['points', 'hearts', 'eingestuhlt', 'dumm_drauf', 'schnellmodus', 'aktivitaet', 'higher_lower', 'werwolf', 'stadt_land_fluss', 'montagsmaler', 'wuerde_eher', 'zwei_wahrheiten', 'kategorien_bombe', 'imposter', 'stadt_land_luege', 'schaetz_imposter', 'meinungs_imposter', 'emoji_erklaerer', 'stille_post', 'speed_kopie'], true)) {
        $upd = db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?');
        $upd->execute([$newMode, $code]);
        if ($newMode === 'schnellmodus') { db()->prepare('UPDATE kr_rooms SET board_round = 1 WHERE code = ?')->execute([$code]); }
        
        if ($newMode === 'points' || $newMode === 'schnellmodus') { header('Location: /modes/board/board.php?code=' . $code); exit; }
        elseif ($newMode === 'werwolf') { header('Location: /modes/werwolf/werwolf.php?code=' . $code); exit; }
        elseif ($newMode === 'stadt_land_fluss') { header('Location: /modes/stadt_land_fluss/slf.php?code=' . $code); exit; }
        elseif ($newMode === 'montagsmaler') { header('Location: /modes/montagsmaler/mm.php?code=' . $code); exit; }
        elseif ($newMode === 'wuerde_eher') { header('Location: /modes/wuerde_eher/wuerde_eher.php?code=' . $code); exit; }
        elseif ($newMode === 'zwei_wahrheiten') { header('Location: /modes/zwei_wahrheiten/zwl.php?code=' . $code); exit; }
        elseif ($newMode === 'kategorien_bombe') { header('Location: /modes/kategorien_bombe/kb.php?code=' . $code); exit; }
        elseif ($newMode === 'imposter') { header('Location: /modes/imposter/imp.php?code=' . $code); exit; }
        elseif ($newMode === 'stadt_land_luege') { header('Location: /modes/stadt_land_luege/slg.php?code=' . $code); exit; }
        elseif ($newMode === 'schaetz_imposter') { header('Location: /modes/schaetz_imposter/sch.php?code=' . $code); exit; }
        elseif ($newMode === 'meinungs_imposter') { header('Location: /modes/meinungs_imposter/mei.php?code=' . $code); exit; }
        elseif ($newMode === 'emoji_erklaerer') { header('Location: /modes/emoji_erklaerer/emo.php?code=' . $code); exit; }
        elseif ($newMode === 'stille_post') { header('Location: /modes/stille_post/sp.php?code=' . $code); exit; }
        elseif ($newMode === 'speed_kopie') { header('Location: /modes/speed_kopie/sk.php?code=' . $code); exit; }
        elseif ($newMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . $code); exit; }
        elseif ($newMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . $code); exit; }
        elseif ($newMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . $code); exit; }
        elseif ($newMode === 'aktivitaet') { header('Location: /modes/aktivitaet/raum.php?code=' . $code); exit; }
        elseif ($newMode === 'higher_lower') { header('Location: /modes/higher_lower/raum.php?code=' . $code); exit; }
    }
}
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
    .mode-switch-box select {
        padding: 6px 10px;
        border-radius: 6px;
        border: none;
        background: #3b2a6b;
        color: #fff;
        font-weight: bold;
        cursor: pointer;
    }
</style>

<form method="POST" class="mode-switch-box" id="modeForm">
    <span style="font-size:14px; color:#fff;"><?= htmlspecialchars(t('modus.label')) ?></span>
    <?php require_once __DIR__ . '/db.php'; require_once __DIR__ . '/auth.php'; ?>
<select name="switch_mode" id="globalModeSel">
        <?php if (mode_selectable('points')): ?><option value="points" <?= $currentMode === 'points' ? 'selected' : '' ?>><?= t('modus.punkte') ?><?= (!mode_enabled('points') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('hearts')): ?><option value="hearts" <?= $currentMode === 'hearts' ? 'selected' : '' ?>>Der Dümmste Fliegt<?= (!mode_enabled('hearts') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('eingestuhlt')): ?><option value="eingestuhlt" <?= $currentMode === 'eingestuhlt' ? 'selected' : '' ?>>Eingeschult<?= (!mode_enabled('eingestuhlt') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('schnellmodus')): ?><option value="schnellmodus" <?= $currentMode === 'schnellmodus' ? 'selected' : '' ?>><?= t('modus.schnell') ?><?= (!mode_enabled('schnellmodus') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('dumm_drauf')): ?><option value="dumm_drauf" <?= $currentMode === 'dumm_drauf' ? 'selected' : '' ?>>Hau drauf<?= (!mode_enabled('dumm_drauf') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('werwolf')): ?><option value="werwolf" <?= $currentMode === 'werwolf' ? 'selected' : '' ?>>Werwolf<?= (!mode_enabled('werwolf') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('stadt_land_fluss')): ?><option value="stadt_land_fluss" <?= $currentMode === 'stadt_land_fluss' ? 'selected' : '' ?>>Stadt Land Fluss<?= (!mode_enabled('stadt_land_fluss') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('montagsmaler')): ?><option value="montagsmaler" <?= $currentMode === 'montagsmaler' ? 'selected' : '' ?>>Montagsmaler<?= (!mode_enabled('montagsmaler') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('aktivitaet')): ?><option value="aktivitaet" <?= $currentMode === 'aktivitaet' ? 'selected' : '' ?>>Activity-Raum<?= (!mode_enabled('aktivitaet') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('higher_lower')): ?><option value="higher_lower" <?= $currentMode === 'higher_lower' ? 'selected' : '' ?>><?= t('modus.hoeher') ?><?= (!mode_enabled('higher_lower') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('wuerde_eher')): ?><option value="wuerde_eher" <?= $currentMode === 'wuerde_eher' ? 'selected' : '' ?>>Wer würde eher…?<?= (!mode_enabled('wuerde_eher') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('zwei_wahrheiten')): ?><option value="zwei_wahrheiten" <?= $currentMode === 'zwei_wahrheiten' ? 'selected' : '' ?>>2 Wahrheiten, 1 Lüge<?= (!mode_enabled('zwei_wahrheiten') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('kategorien_bombe')): ?><option value="kategorien_bombe" <?= $currentMode === 'kategorien_bombe' ? 'selected' : '' ?>>Kategorien-Bombe<?= (!mode_enabled('kategorien_bombe') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('imposter')): ?><option value="imposter" <?= $currentMode === 'imposter' ? 'selected' : '' ?>>Imposter-Wortspiel<?= (!mode_enabled('imposter') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('stadt_land_luege')): ?><option value="stadt_land_luege" <?= $currentMode === 'stadt_land_luege' ? 'selected' : '' ?>>Stadt, Land, Lüge<?= (!mode_enabled('stadt_land_luege') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('schaetz_imposter')): ?><option value="schaetz_imposter" <?= $currentMode === 'schaetz_imposter' ? 'selected' : '' ?>>Schätz-Imposter<?= (!mode_enabled('schaetz_imposter') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('meinungs_imposter')): ?><option value="meinungs_imposter" <?= $currentMode === 'meinungs_imposter' ? 'selected' : '' ?>>Meinungs-Imposter<?= (!mode_enabled('meinungs_imposter') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('emoji_erklaerer')): ?><option value="emoji_erklaerer" <?= $currentMode === 'emoji_erklaerer' ? 'selected' : '' ?>>Emoji-Erklärer<?= (!mode_enabled('emoji_erklaerer') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('stille_post')): ?><option value="stille_post" <?= $currentMode === 'stille_post' ? 'selected' : '' ?>>Stille Post Extrem<?= (!mode_enabled('stille_post') ? t('modus.test') : '') ?></option><?php endif; ?>
        <?php if (mode_selectable('speed_kopie')): ?><option value="speed_kopie" <?= $currentMode === 'speed_kopie' ? 'selected' : '' ?>>Speed-Kopie<?= (!mode_enabled('speed_kopie') ? t('modus.test') : '') ?></option><?php endif; ?>
    </select>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const sel = document.getElementById('globalModeSel');
    if (!sel) return;
    
    sel.addEventListener('change', (e) => {
        const text = sel.options[sel.selectedIndex].text;
        if (confirm(<?= json_encode(t('modus.bestaetigen')) ?>.replace('{name}', text))) {
            document.getElementById('modeForm').submit();
        } else {
            sel.value = "<?= $currentMode ?>";
        }
    });
});
</script>
<!-- Version 1.7 -->
