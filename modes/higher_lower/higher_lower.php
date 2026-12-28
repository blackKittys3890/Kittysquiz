<?php
// Version 1.2
// Higher-Lower mit Bildern (Solo). Ein Bild zeigt den Wert, du tippst, ob das nächste Bild höher oder tiefer liegt.
// Die Einträge (Bild, Wert) kommen später aus dem Fragen-Editor. Bis dahin gibt es keine Einträge.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

// Einträge: Fragen aus Kategorien mit Modus „Höher oder tiefer“ (eigene oder geteilte)
$st = db()->prepare("SELECT q.question, q.answer, q.image_url FROM kr_questions q
    JOIN kr_categories c ON c.id = q.category_id
    WHERE c.modus = 'higher_lower' AND (c.owner_id = ? OR c.geteilt = 1)
    ORDER BY RAND()");
$st->execute([(string)$user['id']]);
$items = [];
foreach ($st->fetchAll() as $z) {
    $items[] = ['name' => $z['question'], 'bild' => (string)($z['image_url'] ?? ''), 'herzen' => (int)$z['answer']];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Höher oder tiefer – KittysQuiz</title>
    <link rel="stylesheet" href="/css/higher_lower.css?v=1">
</head>
<body>
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Höher oder tiefer</h1>
    <div class="hl-stand">Serie: <b id="hlSerie">0</b> · Rekord: <b id="hlRekord">0</b></div>
    <?php if (!$items): ?><p class="hl-info">Noch keine Einträge hinterlegt.</p><?php endif; ?>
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
<!-- Version 1.2 -->
