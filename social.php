<?php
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
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <h1><?= htmlspecialchars($title) ?></h1>
    <p><?= htmlspecialchars($description) ?></p>
</body>
</html>