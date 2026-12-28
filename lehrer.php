<?php
// Version 1.1
// Alle Lehrer-Funktionen auf einer Seite. Nur für Lehrkräfte (kr_profiles.is_teacher).
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/i18n.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user || is_guest()) { header('Location: /index.php'); exit; }
$st = db()->prepare('SELECT is_teacher FROM kr_profiles WHERE user_key = ?');
$st->execute([(string)$user['id']]);
$istLehrer = (int)$st->fetchColumn() === 1;
$de = kr_lang() !== 'en';
$tiles = [
    ['/modes/quiz/quiz.php', '🎯', 'Quiz-Duell (Lehrer)'],
    ['/modes/mathe_fussball/mathe_fussball.php', '⚽', 'Mathe-Fußball (Lehrer)'],
    ['/modes/bibel_fussball/bibel_fussball.php', '📖', 'Bibelfußball (Lehrer)'],
    ['/gast_link.php', '🔗', t('lobby.gast_link')],
    ['/modes/rueckblick/rueckblick.php', '📊', t('lobby.lehrer_rueckblick')],
];
?>
<!DOCTYPE html>
<html lang="<?= $de ? 'de' : 'en' ?>">
<head>
    <link rel="icon" href="/icon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $de ? 'Lehrer-Funktionen' : 'Teacher tools' ?> – KittysQuiz</title>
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
    <p><a class="btn btn-ghost btn-small" href="/lobby.php"><?= $de ? '← Zur Lobby' : '← To the lobby' ?></a></p>
    <section class="card">
        <h1><?= $de ? 'Lehrer-Funktionen' : 'Teacher tools' ?></h1>
        <?php if (!$istLehrer): ?>
            <p class="muted"><?= $de ? 'Diese Funktionen sind nur für Lehrkräfte.' : 'These tools are for teachers only.' ?></p>
        <?php else: ?>
        <div class="funk-grid">
            <?php foreach ($tiles as [$href, $icon, $name]): ?>
                <a class="funk-kachel" href="<?= htmlspecialchars($href) ?>"><span><?= $icon ?></span><span><?= htmlspecialchars($name) ?></span></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</div>
</body>
</html>
