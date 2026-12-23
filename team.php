<?php
// Version 1.0
// Alle Team-Funktionen auf einer Seite. Zeigt nur, was die eigene Rolle erlaubt.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/meldungen_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user || is_guest()) { header('Location: /index.php'); exit; }
$key = (string)$user['id'];
$istAdmin = auth_is_admin();
$istDev = $istAdmin;
if (!$istDev) {
    $rs = db()->prepare("SELECT 1 FROM kr_roles WHERE user_key = ? AND role = 'developer'");
    $rs->execute([$key]);
    $istDev = (bool)$rs->fetchColumn();
}
$darfPruefen = meldung_darf_pruefen();
if (!$istDev && !$darfPruefen) { header('Location: /lobby.php'); exit; }
$de = kr_lang() !== 'en';
$tiles = [];
if ($istDev) $tiles[] = ['/dev.php', '🧪', t('lobby.dev')];
if ($darfPruefen) $tiles[] = ['/admin/admin_meldungen.php', '🛡️', t('lobby.meldungen')];
if ($istAdmin) $tiles[] = ['/admin/index.php', '🛠️', t('lobby.admin')];
?>
<!DOCTYPE html>
<html lang="<?= $de ? 'de' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Team-Funktionen – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.7">
    <style>
        .funk-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
        .funk-kachel { display: flex; align-items: center; gap: 12px; padding: 16px; border-radius: 16px; background: rgba(255,255,255,.07); color: inherit; text-decoration: none; }
        .funk-kachel:hover { background: rgba(255,255,255,.14); }
        .funk-kachel span:first-child { font-size: 22px; }
    </style>
</head>
<body>
<div class="page">
    <p><a href="/lobby.php"><?= $de ? '← Zur Lobby' : '← To the lobby' ?></a></p>
    <section class="card">
        <h1>Team-Funktionen</h1>
        <div class="funk-grid">
            <?php foreach ($tiles as [$href, $icon, $name]): ?>
                <a class="funk-kachel" href="<?= htmlspecialchars($href) ?>"><span><?= $icon ?></span><span><?= htmlspecialchars($name) ?></span></a>
            <?php endforeach; ?>
        </div>
    </section>
</div>
</body>
</html>
