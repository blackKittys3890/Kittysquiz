<?php
require_once 'config.php';
require_once 'db.php';
require_once __DIR__ . '/creator/creator_lib.php';
require_once __DIR__ . '/auth.php';

$stmt = db()->prepare('SELECT c.id, c.user_key, c.name, c.hervorgehoben, c.beschreibung_de, c.beschreibung_en, c.content_sprache, p.avatar FROM kr_creators c LEFT JOIN kr_profiles p ON p.user_key = c.user_key WHERE c.aktiv = 1 ORDER BY c.hervorgehoben DESC');
$stmt->execute();
$creators = $stmt->fetchAll();

$lang = $_GET['lang'] ?? 'en';

if (!in_array($lang, ['de', 'en'], true)) {
    $lang = 'en';
}

if ($lang === 'de') {
    $title = 'Social Media';
    $description = 'Hier findest du unsere Social Media Kanäle und die unserer Content Creators. Folge gerne!';
} else {
    $title = 'Social Media';
    $description = 'Here you can find our social media channels and those of our content creators. Feel free to follow!';
}

?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <meta name="description" content="<?= htmlspecialchars($description) ?>">
    <link rel="stylesheet" href="css/base.css">
    <link rel="stylesheet" href="css/style.css">
</head>

<body>
    <h1><?= htmlspecialchars($title) ?></h1>
    <p><?= htmlspecialchars($description) ?></p>
    <?php foreach ($creators as $creator): ?>
        <?php
        $linkStmt = db()->prepare('SELECT plattform, url FROM kr_creator_links WHERE creator_id = ?');
        $linkStmt->execute([$creator['id']]);
        $links = $linkStmt->fetchAll();
        ?>
        <div class="karte <?= $creator['hervorgehoben'] ? 'hervorgehoben' : '' ?>">
            <img class="creator-avatar" src="<?= htmlspecialchars(kr_avatar((string)$creator['user_key'], $creator['avatar'] ?? null)) ?>" alt="">
            <h2><?= htmlspecialchars($creator['name']) ?></h2>
            <?php
            $beschreibung = $lang === 'de' ? $creator['beschreibung_de'] : $creator['beschreibung_en'];
            if ($beschreibung === null || $beschreibung === '') {
                $beschreibung = $lang === 'de' ? $creator['beschreibung_en'] : $creator['beschreibung_de'];
            }
            $sprache = $creator['content_sprache'] ?? 'de';
            $sprachName = match ($sprache) {
                'en' => $lang === 'de' ? 'Englisch' : 'English',
                'beide' => $lang === 'de' ? 'Deutsch und Englisch' : 'German and English',
                default => $lang === 'de' ? 'Deutsch' : 'German',
            };
            ?>
            <?php if ($beschreibung): ?><p><?= htmlspecialchars($beschreibung) ?></p><?php endif; ?>
            <p class="sprache"><?= htmlspecialchars('Content: ' . $sprachName) ?></p>
            <?php foreach ($links as $link): ?>
                <a href="<?= htmlspecialchars($link['url']) ?>" target="_blank"><img
                        src="img/badges/<?= htmlspecialchars($link['plattform']) ?>-badge.png"
                        alt="Picture of the social media platform: <?= htmlspecialchars($link['plattform']) ?>" width="20" height="20"></a>

            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

</body>

</html>