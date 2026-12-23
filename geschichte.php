<?php
// Version 1.0
// Entwurf: Geschichte von KittysQuiz (noindex, bis der Text freigegeben ist)
require_once __DIR__ . '/i18n.php';
$lang = kr_lang();
$de = $lang !== 'en';
?>
<!DOCTYPE html>
<html lang="<?= $de ? 'de' : 'en' ?>">
<head>
    <link rel="icon" href="/icon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= $de ? 'Die Geschichte von KittysQuiz' : 'The story of KittysQuiz' ?></title>
    <link rel="stylesheet" href="/css/base.css?v=1.7">
</head>
<body>
<div class="page">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php"><?= $de ? '← Zur Lobby' : '← To the lobby' ?></a></p>
    <section class="card">
        <h1><?= $de ? 'Die Geschichte von KittysQuiz' : 'The story of KittysQuiz' ?></h1>
        <?php if ($de): ?>
            <p>KittysQuiz hieß am Anfang KittysRätsel. Der Name hat sich mit der Zeit geändert, weil das Projekt größer wurde als ein einzelnes Rätsel.</p>
            <h2>18. November 2026: Discord-Login</h2>
            <p>Spielerinnen und Spieler können sich mit ihrem Discord-Konto anmelden. Damit gibt es ein eigenes Profil.</p>
            <h2>Ende November 2026: Modi und Abzeichen</h2>
            <p>Rätsel des Tages, das Quiz-Duell, Abzeichen und eine persönliche Statistik kamen dazu.</p>
            <h2>29. November 2026: Adventskalender und Erfolge</h2>
            <p>Ein Türchen pro Tag, dazu Erfolge und eine Erfolgsseite.</p>
            <h2>Anfang Dezember 2026: Creator-Programm</h2>
            <p>Creator können einen eigenen Badge gestalten, ihre Kanäle eintragen und auf der Social-Seite erscheinen.</p>
            <p>Heute ist KittysQuiz eine Webseite, auf der man allein oder mit Freunden Quizfragen beantwortet. Es entsteht weiter, und neue Ideen kommen laufend dazu.</p>
        <?php else: ?>
            <p>KittysQuiz was first called KittysRätsel. The name changed over time as the project grew beyond a single puzzle.</p>
            <h2>18 November 2026: Discord login</h2>
            <p>Players can sign in with their Discord account, which gives them a profile of their own.</p>
            <h2>Late November 2026: game modes and badges</h2>
            <p>Daily puzzles, the quiz duel, badges and a personal statistics page followed.</p>
            <h2>29 November 2026: advent calendar and achievements</h2>
            <p>One door per day, plus achievements and an achievements page.</p>
            <h2>Early December 2026: creator program</h2>
            <p>Creators can design their own badge, add their channels and appear on the social page.</p>
            <p>Today KittysQuiz is a website where you answer quiz questions alone or with friends. It keeps growing, and new ideas keep coming.</p>
        <?php endif; ?>
    </section>
</div>
</body>
</html>
