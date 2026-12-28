<?php
// Version 1.3
// Übersicht: Achievements, eigene Badges und Wochen-Ziele (Anzeige)
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/achievements_lib.php';
require_once __DIR__ . '/weekly_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];
achievement_check_lazy($me);
$verdient = achievements_of($me);
$wochen = weekly_progress($me);
$st = db()->prepare('SELECT badge_code FROM kr_user_badges WHERE user_key = ?');
$st->execute([$me]);
$badges = array_column($st->fetchAll(), 'badge_code');
$eigeneAbz = [];
foreach (db()->query('SELECT code, name, icon FROM kr_badge_defs')->fetchAll() as $d) {
    $eigeneAbz[$d['code']] = ['name' => $d['name'], 'icon' => $d['icon']];
}
function er_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Erfolge – KittysQuiz</title>
    <style>
        body { margin:0; min-height:100vh; font-family: system-ui, sans-serif; color:#fff; padding:20px; box-sizing:border-box;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        .card { max-width:720px; margin:14px auto; background: rgba(255,255,255,.08); border-radius:16px; padding:16px; }
        .item { display:flex; gap:12px; align-items:center; padding:8px 0; border-bottom:1px solid rgba(255,255,255,.08); }
        .item:last-child { border-bottom:none; }
        .ico { font-size:28px; width:40px; text-align:center; }
        .aus { opacity:.4; }
        .muted { opacity:.75; font-size:14px; }
        a { color:#9ff0ff; }
    </style>
</head>
<body>
    <p style="max-width:720px;margin:0 auto"><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a> · <a href="/advent.php">🎄 Adventskalender</a> · <a href="/meine_statistik.php">📊 Meine Statistik</a></p>
    <div class="card">
        <h2>🏆 Achievements</h2>
        <?php foreach (ACHIEVEMENTS as $code => $a):
            $ok = isset($verdient[$code]); ?>
            <div class="item <?= $ok ? '' : 'aus' ?>">
                <div class="ico"><?= $a['icon'] ?></div>
                <div>
                    <strong><?= er_h($a['name']) ?></strong><?= $ok ? ' ✓' : '' ?><br>
                    <span class="muted"><?= er_h($a['desc']) ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="card">
        <h2>📅 Diese Woche</h2>
        <?php foreach ($wochen as $w): ?>
            <div class="item <?= $w['fertig'] ? '' : '' ?>">
                <div class="ico"><?= $w['fertig'] ? '✅' : '⏳' ?></div>
                <div>
                    <strong><?= er_h($w['name']) ?></strong> · <?= (int)$w['stand'] ?>/<?= (int)$w['ziel'] ?><br>
                    <span class="muted"><?= er_h($w['desc']) ?> · Belohnung: Wochenheld 🏅</span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="card">
        <h2>🎖️ Eigene Badges</h2>
        <?php if (!$badges): ?>
            <p class="muted">Noch keine Badges. Der Adventskalender verteilt welche. 🎄</p>
        <?php endif; ?>
        <?php foreach ($badges as $code):
            // Feste Abzeichen aus dem Code, eigene Abzeichen aus der Tabelle kr_badge_defs
            $b = ADVENT_BADGES[$code] ?? ($eigeneAbz[$code] ?? null);
            if (!$b) continue; ?>
            <div class="item"><div class="ico"><?= $b['icon'] ?></div><div><strong><?= er_h($b['name']) ?></strong></div></div>
        <?php endforeach; ?>
    </div>
</body>
</html>
<!-- Version 1.3 -->
