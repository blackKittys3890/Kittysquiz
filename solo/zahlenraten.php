<?php
// Version 1.1
// Zahlenraten (Solo): Eine Zahl von 1 bis 100, 7 Versuche. Hinweise: zu hoch/zu niedrig und wie nah man dran ist.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/achievements_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

if (!isset($_SESSION['zahlenraten']) || isset($_GET['neu'])) {
    $_SESSION['zahlenraten'] = ['ziel' => random_int(1, 100), 'versuche' => [], 'fertig' => false];
    header('Location: /solo/zahlenraten.php'); exit;
}
$spiel = &$_SESSION['zahlenraten'];
$hinweis = '';
$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$spiel['fertig']) {
    $zahl = filter_var($_POST['zahl'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
    if ($zahl === false) {
        $fehler = 'Bitte eine ganze Zahl von 1 bis 100 eingeben.';
    } else {
        $spiel['versuche'][] = $zahl;
        $abstand = abs($zahl - $spiel['ziel']);
        if ($zahl === $spiel['ziel']) {
            $spiel['fertig'] = true;
        } elseif (count($spiel['versuche']) >= 7) {
            $spiel['fertig'] = true;
        }
        header('Location: /solo/zahlenraten.php'); exit;
    }
}

$versuche = $spiel['versuche'];
$letzter = $versuche ? end($versuche) : null;
$gewonnen = $spiel['fertig'] && $letzter === $spiel['ziel'];
if ($gewonnen && count($versuche) <= 3) {
    achievement_grant((string)$user['id'], 'zahl_drei');
}
if ($letzter !== null && !$gewonnen) {
    $abstand = abs($letzter - $spiel['ziel']);
    $richtung = $letzter < $spiel['ziel'] ? 'höher' : 'niedriger';
    $nah = $abstand <= 5 ? 'Sehr heiß!' : ($abstand <= 15 ? 'Warm.' : 'Kalt.');
    $hinweis = "Die Zahl ist $richtung. $nah";
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Zahlenraten – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 420px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        input[type=number] { font-size: 24px; width: 40%; padding: 10px; border-radius: 12px; border: 2px solid #ffd23f; background: #14101f; color: #fff; text-align: center; }
        button { margin-top: 12px; padding: 12px 24px; border: 0; border-radius: 999px; font-weight: 700; font-size: 16px; background: #ffd23f; color: #2a1b00; cursor: pointer; }
        .versuche { margin: 14px 0; font-size: 18px; line-height: 1.8; }
        .hinweis { font-size: 20px; margin-top: 10px; color: #ffd23f; }
        .fehler { color: #ff8a8a; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/solo/index.php">← Solo-Spiele</a></p>
        <h1>Zahlenraten</h1>
        <p>Ich denke an eine Zahl von 1 bis 100. Du hast 7 Versuche.</p>

        <div class="versuche">
            Versuche: <?= $versuche ? implode(', ', array_map('intval', $versuche)) : 'noch keine' ?>
        </div>

        <?php if ($spiel['fertig']): ?>
            <p><?= $gewonnen ? 'Richtig! Du hast es in ' . count($versuche) . ' Versuchen geschafft.' : 'Leider nicht. Die Zahl war <strong>' . (int)$spiel['ziel'] . '</strong>.' ?></p>
            <p><a href="/solo/zahlenraten.php?neu=1"><button type="button">Neues Spiel</button></a></p>
        <?php else: ?>
            <?php if ($hinweis !== ''): ?><div class="hinweis"><?= htmlspecialchars($hinweis) ?></div><?php endif; ?>
            <form method="post">
                <input type="number" name="zahl" min="1" max="100" required autofocus>
                <br><button type="submit">Raten</button>
            </form>
            <p>Noch <?= 7 - count($versuche) ?> Versuche.</p>
            <?php if ($fehler !== ''): ?><div class="fehler"><?= htmlspecialchars($fehler) ?></div><?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
<!-- Version 1.0 -->
