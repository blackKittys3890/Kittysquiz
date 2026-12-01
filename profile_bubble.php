<?php
// Version 1.5
// Profilbild unten links (Kreis). Führt zu „Mein Profil“. Nur für angemeldete Nutzer.
if (empty($_SESSION['discord_user'])) return;
// Auf dem Spielfeld kein Profil-Kreis
if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'board.php')) return;
require_once __DIR__ . '/achievements_lib.php';
$u = $_SESSION['discord_user'];
$avatar = kr_avatar((string)$u['id'], $u['avatar'] ?? null);
$name = (string)($u['name'] ?? $u['username'] ?? '');
$rahmen = advent_rahmen((string)$u['id']);
$designs = user_designs((string)$u['id']);
$designKlasse = '';
foreach ($designs as $dc) {
    if ($dc !== 'eigener_titel' && isset(ADVENT_DESIGNS[$dc])) { $designKlasse = 'design-' . $dc; break; }
}
?>
<?php if ($rahmen || $designs): ?>
<style>
    .profile-bubble.xmas-frame { box-shadow: 0 0 0 3px #fff, 0 0 0 6px #d62828, 0 0 16px 6px rgba(255,255,255,.55); }
    .profile-bubble.design-gold { box-shadow: 0 0 0 3px #f5c542, 0 0 14px 4px rgba(245,197,66,.7); }
    .profile-bubble.design-eis { box-shadow: 0 0 0 3px #bfeaff, 0 0 14px 4px rgba(120,200,255,.8); }
    .profile-bubble.design-wald { box-shadow: 0 0 0 3px #1f6b3f, 0 0 12px 4px rgba(60,170,100,.7); }
    .profile-bubble.design-feuer { box-shadow: 0 0 0 3px #ff7a1a, 0 0 16px 6px rgba(255,80,20,.7); }
    .profile-bubble.design-sternenhimmel { box-shadow: 0 0 0 3px #1d2a6b, 0 0 18px 6px rgba(160,140,255,.8); }
</style>
<?php endif; ?>
<?php $side = str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'board.php') ? 'right' : 'left'; ?>
<a class="profile-bubble <?= $side ?><?= $rahmen ? ' xmas-frame' : '' ?><?= $designKlasse ? ' ' . $designKlasse : '' ?>" href="/profile/index.php" title="Mein Profil: <?= htmlspecialchars($name) ?>">
    <img src="<?= htmlspecialchars($avatar) ?>" alt="">
</a>
<?php
// Version 1.5
