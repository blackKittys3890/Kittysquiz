<?php
// Version 1.0
// Higher-Lower mit Bildern (Solo). Ein Bild zeigt den Wert, du tippst, ob das nächste Bild höher oder tiefer liegt.
// Bilder liegen unter /img/higher_lower/<slug>.png. Fehlt ein Bild, zeigt die Seite den Namen als Platzhalter.
// Die Werte (Herzen) bitte vor dem Einsatz prüfen.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

// name => [Bildname, Herzen]
const HL_ITEMS = [
    ['Zombie', 'zombie', 10], ['Skelett', 'skeleton', 10], ['Creeper', 'creeper', 10], ['Spinne', 'spider', 8],
    ['Enderman', 'enderman', 20], ['Ghast', 'ghast', 5], ['Lohe', 'blaze', 10], ['Eisengolem', 'iron_golem', 50],
    ['Enderdrache', 'ender_dragon', 100], ['Wither', 'wither', 150], ['Warden', 'warden', 250], ['Huhn', 'chicken', 2],
    ['Kuh', 'cow', 5], ['Schwein', 'pig', 5], ['Schaf', 'sheep', 4], ['Fledermaus', 'bat', 3],
    ['Wolf', 'wolf', 4], ['Dorfbewohner', 'villager', 10], ['Verwüster', 'ravager', 50], ['Wächter', 'elder_guardian', 40],
    ['Wächter (klein)', 'guardian', 15], ['Phantom', 'phantom', 10], ['Shulker', 'shulker', 15], ['Vindicator', 'vindicator', 12],
];
$items = [];
foreach (HL_ITEMS as [$name, $slug, $herzen]) {
    $items[] = ['name' => $name, 'bild' => '/img/higher_lower/' . $slug . '.png', 'herzen' => $herzen];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Höher oder tiefer – KittysRätsel</title>
    <link rel="stylesheet" href="/css/higher_lower.css?v=1">
</head>
<body>
    <p><a href="/lobby.php">← Zur Lobby</a></p>
    <h1>Höher oder tiefer</h1>
    <div class="hl-stand">Serie: <b id="hlSerie">0</b> · Rekord: <b id="hlRekord">0</b></div>
    <div class="hl-karten">
        <div class="hl-karte" id="hlA"></div>
        <div class="hl-karte" id="hlB"></div>
    </div>
    <div class="hl-knoepfe" id="hlKnoepfe">
        <button class="hl-btn" data-wahl="hoeher" type="button">⬆ Höher</button>
        <button class="hl-btn" data-wahl="tiefer" type="button">⬇ Tiefer</button>
    </div>
    <p class="hl-info" id="hlInfo"></p>
    <button class="hl-btn grau" id="hlNeu" type="button" style="display:none">Neue Runde</button>
    <script>
        const HL_ITEMS = <?= json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="/js/higher_lower.js?v=1"></script>
</body>
</html>
<!-- Version 1.0 -->
