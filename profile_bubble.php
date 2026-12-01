<?php
// Version 1.4
// Profilbild unten links (Kreis). Führt zu „Mein Profil“. Nur für angemeldete Nutzer.
if (empty($_SESSION['discord_user'])) return;
// Auf dem Spielfeld kein Profil-Kreis
if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'board.php')) return;
require_once __DIR__ . '/achievements_lib.php';
$u = $_SESSION['discord_user'];
$avatar = kr_avatar((string)$u['id'], $u['avatar'] ?? null);
$name = (string)($u['name'] ?? $u['username'] ?? '');
$rahmen = advent_rahmen((string)$u['id']);
?>
<?php if ($rahmen): ?>
<style>
    .profile-bubble.xmas-frame { box-shadow: 0 0 0 3px #fff, 0 0 0 6px #d62828, 0 0 16px 6px rgba(255,255,255,.55); }
</style>
<?php endif; ?>
<?php $side = str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'board.php') ? 'right' : 'left'; ?>
<a class="profile-bubble <?= $side ?><?= $rahmen ? ' xmas-frame' : '' ?>" href="/profile/index.php" title="Mein Profil: <?= htmlspecialchars($name) ?>">
    <img src="<?= htmlspecialchars($avatar) ?>" alt="">
</a>
<?php
// Version 1.4
