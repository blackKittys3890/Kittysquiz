<?php
// Version 1.0
// Solo-Spiele: alle Einzelspiel-Modi an einem Ort. Tägliche Spiele zeigen, ob sie heute schon gespielt wurden.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/daily/daily_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];
daily_schema();

// [Name, Adresse, Beschreibung, täglich? (Schlüssel für den Status oder null)]
$spiele = [
    ['Wordle', '/daily/wordle.php', 'Ein Wort pro Tag, 6 Versuche.', 'wordle'],
    ['Mathe', '/daily/mathe.php', 'Fünf Aufgaben pro Tag, für alle gleich.', 'mathe'],
    ['Wörterkette', '/kette/kette.php', 'Wort mit dem letzten Buchstaben finden, 12 Sekunden pro Wort.', null],
    ['Zahlenraten', '/solo/zahlenraten.php', 'Eine Zahl von 1 bis 100 in 7 Versuchen.', null],
    ['Reaktionstest', '/solo/reaktion.php', 'Fünf Runden, so schnell wie möglich klicken.', null],
    ['Merkspiel', '/solo/merkspiel.php', 'Die Reihenfolge der Felder merken und nachklicken.', null],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Solo-Spiele – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 420px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        .spiel { display: block; text-decoration: none; color: #fff; background: rgba(255,255,255,.06); border-radius: 14px; padding: 12px 14px; margin: 10px 0; }
        .spiel:hover { background: rgba(255,255,255,.14); }
        .status { font-size: 13px; color: #7dffa0; }
        .offen { font-size: 13px; color: #cfc7e6; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/lobby.php">← Lobby</a></p>
        <h1>Solo-Spiele</h1>
        <p>Diese Spiele spielst du allein, ohne Raum.</p>
        <?php foreach ($spiele as [$name, $url, $beschreibung, $taeglich]):
            $zeile = $taeglich ? daily_hole($me, $taeglich) : null; ?>
            <a class="spiel" href="<?= $url ?>">
                <strong><?= htmlspecialchars($name) ?></strong><br>
                <span class="offen"><?= htmlspecialchars($beschreibung) ?></span>
                <?php if ($taeglich): ?>
                    <br><?= $zeile && $zeile['fertig'] ? '<span class="status">Heute erledigt (' . (int)$zeile['punkte'] . ' Punkte)</span>' : '<span class="offen">Heute noch offen</span>' ?>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
</body>
</html>
<!-- Version 1.0 -->
