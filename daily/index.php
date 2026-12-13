<?php
// Version 1.0
// Hub für die täglichen Spiele: jedes Spiel nur einmal am Tag.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once __DIR__ . '/daily_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];
daily_schema();

$spiele = [
    'wordle' => ['Wordle', '/daily/wordle.php', 'Ein Wort pro Tag, 6 Versuche.'],
    'mathe' => ['Mathe', '/daily/mathe.php', 'Fünf Aufgaben pro Tag, für alle gleich.'],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Tägliche Spiele – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 420px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        .spiel { display: block; text-decoration: none; color: #fff; background: rgba(255,255,255,.08); border-radius: 16px; padding: 16px; margin: 12px 0; }
        .spiel:hover { background: rgba(255,255,255,.16); }
        .erledigt { color: #7dffa0; font-size: 14px; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/lobby.php">← Lobby</a></p>
        <h1>Tägliche Spiele</h1>
        <p>Jedes Spiel gibt es einmal am Tag. Der neue Tag beginnt um 0:00 Uhr deutscher Zeit.</p>
        <?php foreach ($spiele as $key => [$name, $url, $beschreibung]):
            $zeile = daily_hole($me, $key); ?>
            <a class="spiel" href="<?= $url ?>">
                <strong><?= htmlspecialchars($name) ?></strong><br>
                <?= htmlspecialchars($beschreibung) ?><br>
                <?php if ($zeile && $zeile['fertig']): ?>
                    <span class="erledigt">Heute erledigt (<?= (int)$zeile['punkte'] ?> Punkte)</span>
                <?php else: ?>
                    <span>Noch offen</span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
</body>
</html>
