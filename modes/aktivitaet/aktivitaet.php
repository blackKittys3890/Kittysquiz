<?php
// Version 1.1
// Activity-Modus (Solo-Übung): Ein Begriff aus deinen Fragen oder geteilten Paketen wird gezeigt.
// Zeichnen, Pantomime oder Beschreiben (dann mit Tabu-Wörtern). 60 Sekunden pro Begriff.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$modus = in_array($_GET['modus'] ?? '', ['zeichnen', 'pantomime', 'beschreiben'], true) ? $_GET['modus'] : 'zeichnen';
$st = db()->prepare("SELECT q.id, q.answer, q.tabu, c.name AS kategorie
    FROM kr_questions q JOIN kr_categories c ON c.id = q.category_id
    WHERE c.modus = 'aktivitaet' AND (c.owner_id = ? OR c.geteilt = 1) AND q.answer <> ''
    ORDER BY RAND() LIMIT 1");
$st->execute([$me]);
$begriff = $st->fetch() ?: null;
$tabu = $begriff && !empty($begriff['tabu']) ? array_values(array_filter(explode(',', $begriff['tabu']))) : [];
$modi = ['zeichnen' => 'Zeichnen', 'pantomime' => 'Pantomime', 'beschreiben' => 'Beschreiben (mit Tabu-Wörtern)'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activity-Modus – KittysQuiz</title>
    <link rel="stylesheet" href="/css/aktivitaet.css?v=1">
</head>
<body>
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Activity-Modus</h1>
    <form method="get" class="akt-modus">
        <?php foreach ($modi as $k => $label): ?>
            <label><input type="radio" name="modus" value="<?= $k ?>" <?= $modus === $k ? 'checked' : '' ?> onchange="this.form.submit()"> <?= htmlspecialchars($label) ?></label>
        <?php endforeach; ?>
    </form>
    <?php if (!$begriff): ?>
        <p class="akt-info">Noch keine Begriffe. Lege in den Fragen eine Kategorie mit Antworten an, oder nimm eine geteilte Kategorie einer anderen Person.</p>
    <?php else: ?>
        <div class="akt-karte">
            <div class="akt-kategorie"><?= htmlspecialchars($begriff['kategorie']) ?></div>
            <div class="akt-begriff"><?= htmlspecialchars($begriff['answer']) ?></div>
            <?php if ($modus === 'beschreiben' && $tabu): ?>
                <div class="akt-tabu">Verboten: <?= htmlspecialchars(implode(', ', $tabu)) ?></div>
            <?php elseif ($modus === 'beschreiben'): ?>
                <div class="akt-tabu">Keine Tabu-Wörter für diesen Begriff hinterlegt.</div>
            <?php endif; ?>
            <div class="akt-zeit" id="aktZeit">60</div>
            <div class="akt-knoepfe">
                <button type="button" id="aktErraten">✅ Erraten</button>
                <button type="button" class="grau" id="aktStart">▶ Start</button>
                <a class="akt-btn grau" href="?modus=<?= htmlspecialchars($modus) ?>">Nächster Begriff</a>
            </div>
            <p class="akt-info" id="aktInfo"></p>
        </div>
    <?php endif; ?>
    <script src="/js/aktivitaet.js?v=1"></script>
</body>
</html>
<!-- Version 1.0 -->
