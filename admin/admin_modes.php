<?php
// Version 1.12
// Admin-Seite: Spielmodi ein- und ausschalten (z. B. für die Testphase).
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/mode_release_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) {
    http_response_code(403);
    exit('Kein Zugriff. <a href="/team.php">Team-Funktionen</a>');
}

$modes = [
    'points' => 'Punkte-Board',
    'hearts' => 'Der Dümmste Fliegt',
    'eingestuhlt' => 'Eingeschult',
    'dumm_drauf' => 'Hau drauf',
        'werwolf' => 'Werwolf',
        'stadt_land_fluss' => 'Stadt Land Fluss',
        'montagsmaler' => 'Montagsmaler',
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
    'schnellmodus' => 'Schnellmodus (Punkte-Board)',
    'aktivitaet' => 'Activity-Raum',
    'higher_lower' => 'Höher oder Tiefer',
];

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($modes as $key => $label) {
        $on = isset($_POST['on'][$key]) ? 1 : 0;
        db()->prepare('INSERT INTO kr_modes (mode_key, enabled) VALUES (?, ?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)')
            ->execute([$key, $on]);
    }
    kr_setting_schreiben('tester_unveroeffentlicht', isset($_POST['tester_vorab']) ? '1' : '0');
    foreach ($modes as $key => $label) {
        kr_setting_schreiben('tester_mode_' . $key, isset($_POST['tester_mode'][$key]) ? '1' : '0');
    }
    foreach ($modes as $key => $label) {
        $roh = trim((string)($_POST['release'][$key] ?? ''));
        $wert = '';
        if ($roh !== '') {
            $zeit = DateTime::createFromFormat('Y-m-d\TH:i', $roh, new DateTimeZone('Europe/Berlin'));
            if ($zeit) $wert = $zeit->format('Y-m-d H:i:s');
        }
        kr_setting_schreiben('mode_release_' . $key, $wert);
    }
    $msg = 'Gespeichert.';
}

$enabled = [];
foreach ($modes as $key => $label) {
    $enabled[$key] = mode_enabled($key);
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Modi verwalten – <?= htmlspecialchars(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <link rel="stylesheet" href="/css/base.css?v=1.2">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
</head>
<body>
<div class="page">
    <header class="topbar">
        <div class="brand">Modi verwalten</div>
        <a class="btn btn-ghost btn-small" href="/team.php">Team-Funktionen</a>
    </header>

    <?php if ($msg): ?><div class="card msg" style="margin-bottom:18px;"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <section class="card">
        <h2>Welche Modi sind für alle sichtbar?</h2>
        <p class="muted">Ausgeschaltete Modi sieht nur der Admin, und zwar mit dem Zusatz „(Test)“.</p>
        <form method="post" class="invite-form">
            <?php foreach ($modes as $key => $label): ?>
                <label class="remember">
                    <input type="checkbox" name="on[<?= htmlspecialchars($key) ?>]" value="1" <?= $enabled[$key] ? 'checked' : '' ?>>
                    <?= htmlspecialchars($label) ?>
                </label>
                <?php
                $releaseRoh = kr_setting_lesen('mode_release_' . $key) ?: (MODE_RELEASE[$key] ?? '');
                $releaseWert = $releaseRoh !== '' ? str_replace(' ', 'T', substr($releaseRoh, 0, 16)) : '';
                ?>
                <div class="muted" style="font-size:13px; margin:-4px 0 8px 26px;">
                    Veröffentlichung (Berliner Zeit):
                    <input type="datetime-local" name="release[<?= htmlspecialchars($key) ?>]" value="<?= htmlspecialchars($releaseWert) ?>">
                </div>
                <div class="muted" style="font-size:13px; margin:-4px 0 8px 26px;">
                    <label><input type="checkbox" name="tester_mode[<?= htmlspecialchars($key) ?>]" value="1" <?= kr_tester_darf_modus($key) ? 'checked' : '' ?>> Tester dürfen diesen Modus spielen</label>
                </div>
            <?php endforeach; ?>
            <hr>
            <label class="remember">
                <input type="checkbox" name="tester_vorab" value="1" <?= kr_tester_darf_unveroeffentlicht() ? 'checked' : '' ?>>
                Tester dürfen unveröffentlichte Modi (mit Termin) schon vorab spielen
            </label>
            <button type="submit" class="btn btn-block">Speichern</button>
        </form>
    </section>
</div>
</body>
</html>
<!-- Version 1.2 -->