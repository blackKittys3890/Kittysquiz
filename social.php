<?php
require_once 'config.php';
require_once 'db.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/creator/creator_lib.php';

$stmt = db()->prepare('SELECT badge_bild, id, name, hervorgehoben, beschreibung_de, beschreibung_en, content_sprache FROM kr_creators WHERE aktiv = 1 ORDER by hervorgehoben DESC');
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
    <link rel="stylesheet" href="css/lobby.css?v=1.1">
    <link rel="stylesheet" href="css/style.css">
</head>

<body>
    <header>
        <a class="btn btn-ghost btn-small" href="/lobby.php"><?= htmlspecialchars(t('prof.zur_lobby')) ?></a>
    </header>
    <h1><?= htmlspecialchars($title) ?></h1>
    <p><?= htmlspecialchars($description) ?></p>
    <?php foreach ($creators as $creator): ?>
        <?php
        $linkStmt = db()->prepare('SELECT plattform, url FROM kr_creator_links WHERE creator_id = ?');
        $linkStmt->execute([$creator['id']]);
        $links = $linkStmt->fetchAll();

        $beschreibung = $creator['beschreibung_' . $lang] ?? null;
        if (!$beschreibung) {
            $andereSprache = $lang === 'de' ? 'en' : 'de';
            $beschreibung = $creator['beschreibung_' . $andereSprache] ?? null;
        }

        $sprachLabel = KR_CREATOR_CONTENT_SPRACHEN[$creator['content_sprache']] ?? '';
        ?>
        <div class="karte <?= $creator['hervorgehoben'] ? 'hervorgehoben' : '' ?>">
            <h2><?= htmlspecialchars($creator['name']) ?></h2>
            <?php if ($beschreibung): ?>
                <p><?= htmlspecialchars($beschreibung) ?></p>
            <?php endif; ?>
            <p><?= htmlspecialchars($sprachLabel) ?></p>
            <?php foreach ($links as $link): ?>
                <a href="<?= htmlspecialchars($link['url']) ?>" target="_blank"><img
                        src="img/badges/<?= htmlspecialchars($link['plattform']) ?>-badge.png"
                        alt="Picture of the social media platform: <?= htmlspecialchars($link['plattform']) ?>" width="20"
                        height="20"></a>
            <?php endforeach; ?>
                        <img
                        src="img/creator/<?= htmlspecialchars($creator['badge_bild']) ?>"
                        alt="The Badge from the creator: <?= htmlspecialchars($creator['name']) ?>" width="25"
                        height="25"></a>
        </div>
    <?php endforeach; ?>

</body>

</html>
