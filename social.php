<?php
require_once 'config.php';
require_once 'db.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/creator/creator_lib.php';

$stmt = db()->prepare('SELECT badge_bild, id, name, hervorgehoben, beschreibung_de, beschreibung_en, content_sprache FROM kr_creators WHERE aktiv = 1 ORDER BY hervorgehoben DESC, name');
$stmt->execute();
$creators = $stmt->fetchAll();

$linksByCreator = [];
$linkStmt = db()->query('SELECT l.creator_id, l.plattform, l.url
    FROM kr_creator_links l
    INNER JOIN kr_creators c ON c.id = l.creator_id
    WHERE c.aktiv = 1
    ORDER BY l.creator_id, l.plattform');
foreach ($linkStmt->fetchAll() as $link) {
    $platform = (string)$link['plattform'];
    if (!isset(KR_CREATOR_PLATTFORMEN[$platform]) || !creator_link_gueltig((string)$link['url'], KR_CREATOR_PLATTFORMEN[$platform])) continue;
    $linksByCreator[(int)$link['creator_id']][] = $link;
}

$lang = kr_lang();

if ($lang === 'de') {
    $title = 'Social Media';
    $description = 'Entdecke unsere Social-Media-Kanäle und die Creator aus der Kittysquiz-Community.';
    $backLabel = 'Zur Lobby';
    $featuredLabel = 'Empfohlen';
    $emptyMessage = 'Aktuell gibt es noch keine Creator-Profile.';
    $noLinksMessage = 'Noch keine Kanäle verlinkt.';
    $platformLinkLabel = 'Kanal auf';
    $creatorBadgeLabel = 'Creator-Badge von';
} else {
    $title = 'Social Media';
    $description = 'Explore our social media channels and creators from the Kittysquiz community.';
    $backLabel = 'Back to lobby';
    $featuredLabel = 'Featured';
    $emptyMessage = 'There are no creator profiles yet.';
    $noLinksMessage = 'No channels linked yet.';
    $platformLinkLabel = 'Channel on';
    $creatorBadgeLabel = 'Creator badge for';
}

$platformNames = [
    'youtube' => 'YouTube',
    'twitch' => 'Twitch',
    'tiktok' => 'TikTok',
    'instagram' => 'Instagram',
];
$languageLabels = $lang === 'de'
    ? [
        'Content auf Deutsch' => 'Deutsch',
        'Content auf Englisch' => 'Englisch',
        'Content in beiden Sprachen / Content in both languages' => 'Deutsch und Englisch',
    ]
    : [
        'Content auf Deutsch' => 'German',
        'Content auf Englisch' => 'English',
        'Content in beiden Sprachen / Content in both languages' => 'German and English',
    ];
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico">
    <title><?= htmlspecialchars($title) ?></title>
    <meta name="description" content="<?= htmlspecialchars($description) ?>">
    <link rel="stylesheet" href="/css/base.css">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
    <link rel="stylesheet" href="/css/social.css?v=1">
</head>

<body>
    <header class="topbar social-topbar">
        <a class="brand" href="/lobby.php">Kittysquiz</a>
        <a class="btn btn-ghost btn-small" href="/lobby.php"><?= htmlspecialchars($backLabel) ?></a>
    </header>

    <main class="page social-page">
        <section class="social-intro">
            <p class="social-eyebrow"><?= $lang === 'de' ? 'UNSERE COMMUNITY' : 'OUR COMMUNITY' ?></p>
            <h1><?= htmlspecialchars($title) ?></h1>
            <p class="social-description"><?= htmlspecialchars($description) ?></p>
        </section>

        <?php if (!$creators): ?>
            <p class="social-empty"><?= htmlspecialchars($emptyMessage) ?></p>
        <?php else: ?>
            <section class="social-grid" aria-label="<?= htmlspecialchars($title) ?>">
                <?php foreach ($creators as $creator): ?>
                    <?php
                    $creatorId = (int)$creator['id'];
                    $descriptionText = trim((string)($creator['beschreibung_' . $lang] ?? ''));
                    if ($descriptionText === '') {
                        $otherLanguage = $lang === 'de' ? 'en' : 'de';
                        $descriptionText = trim((string)($creator['beschreibung_' . $otherLanguage] ?? ''));
                    }
                    $contentLanguage = $languageLabels[(string)($creator['content_sprache'] ?? '')] ?? '';
                    $creatorLinks = $linksByCreator[$creatorId] ?? [];
                    ?>
                    <article class="social-creator-card<?= !empty($creator['hervorgehoben']) ? ' is-featured' : '' ?>">
                        <header class="social-creator-header">
                            <?php if (!empty($creator['badge_bild'])): ?>
                                <img class="social-creator-badge"
                                    src="/img/creator/<?= htmlspecialchars((string)$creator['badge_bild']) ?>"
                                    alt="<?= htmlspecialchars($creatorBadgeLabel . ' ' . (string)$creator['name']) ?>"
                                    width="52" height="52">
                            <?php endif; ?>
                            <div class="social-creator-heading">
                                <h2><?= htmlspecialchars((string)$creator['name']) ?></h2>
                                <?php if ($contentLanguage !== ''): ?>
                                    <span class="social-language"><?= htmlspecialchars($contentLanguage) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($creator['hervorgehoben'])): ?>
                                <span class="social-featured"><?= htmlspecialchars($featuredLabel) ?></span>
                            <?php endif; ?>
                        </header>

                        <?php if ($descriptionText !== ''): ?>
                            <p class="social-creator-description"><?= htmlspecialchars($descriptionText) ?></p>
                        <?php endif; ?>

                        <?php if ($creatorLinks): ?>
                            <nav class="social-platforms" aria-label="<?= htmlspecialchars((string)$creator['name']) ?>">
                                <?php foreach ($creatorLinks as $link): ?>
                                    <?php
                                    $platform = (string)$link['plattform'];
                                    if (!isset($platformNames[$platform])) continue;
                                    $platformName = $platformNames[$platform];
                                    ?>
                                    <a class="social-platform-link"
                                        href="<?= htmlspecialchars((string)$link['url']) ?>"
                                        target="_blank" rel="noopener noreferrer"
                                        aria-label="<?= htmlspecialchars($platformLinkLabel . ' ' . $platformName) ?>">
                                        <img src="/img/badges/<?= htmlspecialchars($platform) ?>-badge.png"
                                            alt="" width="20" height="20" aria-hidden="true">
                                        <span><?= htmlspecialchars($platformName) ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </nav>
                        <?php else: ?>
                            <p class="social-no-links"><?= htmlspecialchars($noLinksMessage) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>
</body>

</html>