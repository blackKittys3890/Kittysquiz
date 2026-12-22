<?php
// Version 1.9
// Profilbild unten links (Kreis). Führt zu „Mein Profil“. Nur für angemeldete Nutzer.
if (empty($_SESSION['discord_user'])) return;
// Auf dem Spielfeld kein Profil-Kreis
if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'board.php')) return;
require_once __DIR__ . '/achievements_lib.php';
$u = $_SESSION['discord_user'];
$avatar = kr_avatar((string)$u['id'], $u['avatar'] ?? null);
$name = (string)($u['name'] ?? $u['username'] ?? '');
$kos = kosmetik_aktiv((string)$u['id']);
$rahmenKlasse = $kos['rahmen'] ? ' design-' . $kos['rahmen'] : '';
?>
<style>
    .profile-bubble.in-drawer { display: block; position: relative; left: auto; bottom: auto; width: 44px; height: 44px; margin: 4px auto 14px; }
    .profile-bubble.design-gold { box-shadow: 0 0 0 3px #f5c542, 0 0 14px 4px rgba(245,197,66,.7); }
    .profile-bubble.design-eis { box-shadow: 0 0 0 3px #bfeaff, 0 0 14px 4px rgba(120,200,255,.8); }
    .profile-bubble.design-wald { box-shadow: 0 0 0 3px #1f6b3f, 0 0 12px 4px rgba(60,170,100,.7); }
    .profile-bubble.design-feuer { box-shadow: 0 0 0 3px #ff7a1a, 0 0 16px 6px rgba(255,80,20,.7); }
    .profile-bubble.design-sternenhimmel { box-shadow: 0 0 0 3px #1d2a6b, 0 0 18px 6px rgba(160,140,255,.8); }
    .profile-bubble.design-krone { box-shadow: 0 0 0 3px #ffd700, 0 0 0 6px #fff3a0, 0 0 18px 8px rgba(255,215,0,.6); }
    .profile-bubble.design-schneeflocke { box-shadow: 0 0 0 3px #fff, 0 0 0 6px #d62828, 0 0 16px 6px rgba(255,255,255,.55); }
</style>
<?php $side = str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'board.php') ? 'right' : 'left'; ?>
<a class="profile-bubble <?= $side ?><?= $rahmenKlasse ?><?= !empty($bubbleInDrawer) ? ' in-drawer' : '' ?>" href="/profile/index.php" title="Mein Profil: <?= htmlspecialchars($name) ?>">
    <img src="<?= htmlspecialchars($avatar) ?>" alt="">
</a>
<?php
// Version 1.7
