<?php
// Version 1.1
// Couch-Spiele: alles, was man an einem Gerät spielt. Allein oder zu mehreren (bis zu 4 Personen).
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/daily/daily_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];
daily_schema();

// [Name, Adresse, Beschreibung, täglich? (Schlüssel für den Status), wie viele Personen (min, max) oder null für allein]
$solo = [
    ['Wordle', '/daily/wordle.php', 'Ein Wort pro Tag, 6 Versuche.', 'wordle'],
    ['Mathe', '/daily/mathe.php', 'Fünf Aufgaben pro Tag, für alle gleich.', 'mathe'],
    ['Wörterkette', '/kette/kette.php', 'Wort mit dem letzten Buchstaben finden, 12 Sekunden pro Wort.', null],
    ['Zahlenraten', '/solo/zahlenraten.php', 'Eine Zahl von 1 bis 100 in 7 Versuchen.', null],
    ['Reaktionstest', '/solo/reaktion.php', 'Fünf Runden, so schnell wie möglich klicken.', null],
    ['Merkspiel', '/solo/merkspiel.php', 'Die Reihenfolge der Felder merken und nachklicken.', null],
];
$gruppe = [
    ['Vier gewinnt', '/couch/vier.php', 'Vier Steine in einer Reihe.', 2, 2],
    ['Schach', '/couch/schach.php', 'Klassisches Schach mit Schach-Prüfung, Matt und Patt. Ohne Rochade.', 2, 2],
    ['Schiffe versenken', '/couch/schiffe.php', 'Zufällige Flotten, reihum schießen, Gerät wird weitergegeben.', 2, 2],
    ['Memory', '/couch/memory.php', 'Paare finden, reihum.', 1, 4],
    ['Wer zuerst?', '/couch/wer_zuerst.php', 'Wer zuerst drückt, bekommt den Punkt.', 2, 4],
    ['Stille Post', '/couch/stille_post.php', 'Jeder schreibt den Satz neu, und am Ende sieht man, was daraus wurde.', 2, 4],
    ['Zielwurf', '/couch/zielwurf.php', 'Drei Würfe pro Person, bis zu 10 Punkte pro Wurf.', 1, 4],
    ['Schätz-Wettlauf', '/couch/schaetz.php', 'Schätzfragen, wer am nächsten dran ist, bekommt den Punkt.', 1, 4],
    ['Galgenmännchen', '/couch/galgen.php', 'Eine Person denkt sich ein Wort aus, die anderen raten.', 2, 4],
    ['Feuer-Ball', '/couch/feuerball.php', 'Der Ball brennt, wer explodiert, verliert ein Leben.', 3, 4],
    ['Plus-Minus-Duell', '/couch/plus_minus.php', 'Zehn Rechenaufgaben, reihum, mit 8 Sekunden Zeit.', 2, 2],
    ['DJ Monopoly', '/couch/monopoly.php', 'Straßen kaufen, Miete kassieren, bis einer übrig ist.', 2, 4],
    ['Wort-Entwirrer', '/couch/wort_entwirrer.php', 'Buchstaben sortieren, wer das Wort zuerst hat, bekommt den Punkt.', 1, 4],
    ['Wer ist es?', '/couch/wer_ist_es.php', 'Ja/Nein-Fragen stellen, das Tier der anderen Person erraten.', 2, 2],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Couch-Spiele – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 440px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        h2 { font-size: 17px; margin: 22px 0 6px; color: #ffd23f; }
        .spiel { display: block; text-decoration: none; color: #fff; background: rgba(255,255,255,.06); border-radius: 14px; padding: 12px 14px; margin: 10px 0; }
        .spiel:hover { background: rgba(255,255,255,.14); }
        .offen { font-size: 13px; color: #cfc7e6; }
        .status { font-size: 13px; color: #7dffa0; }
        .namen input { width: calc(50% - 6px); margin: 4px 3px; padding: 8px; border-radius: 10px; border: 1px solid rgba(255,255,255,.25); background: #14101f; color: #fff; }
        .hinweis { font-size: 13px; color: #cfc7e6; }
    </style>
</head>
<body>
    <div class="card">
        <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
        <h1>Couch-Spiele</h1>
        <p>Spiele, die man an einem Gerät spielt. Allein oder zu mehreren.</p>

        <h2>Mitspielende (optional, bis zu 4)</h2>
        <div class="namen" id="namen">
            <input type="text" maxlength="20" placeholder="Name 1"><input type="text" maxlength="20" placeholder="Name 2"><input type="text" maxlength="20" placeholder="Name 3"><input type="text" maxlength="20" placeholder="Name 4">
        </div>
        <p class="hinweis">Leer lassen, dann heißen die Spielenden „Spieler 1“, „Spieler 2“ usw.</p>

        <h2>Allein</h2>
        <?php foreach ($solo as [$name, $url, $beschreibung, $taeglich]):
            $zeile = $taeglich ? daily_hole($me, $taeglich) : null; ?>
            <a class="spiel" href="<?= $url ?>">
                <strong><?= htmlspecialchars($name) ?></strong><br>
                <span class="offen"><?= htmlspecialchars($beschreibung) ?></span>
                <?php if ($taeglich): ?>
                    <br><?= $zeile && $zeile['fertig'] ? '<span class="status">Heute erledigt (' . (int)$zeile['punkte'] . ' Punkte)</span>' : '<span class="offen">Heute noch offen</span>' ?>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <h2>Mit mehreren am Gerät</h2>
        <?php foreach ($gruppe as [$name, $url, $beschreibung]): ?>
            <a class="spiel mehrere" href="<?= $url ?>" data-basis="<?= $url ?>">
                <strong><?= htmlspecialchars($name) ?></strong><br>
                <span class="offen"><?= htmlspecialchars($beschreibung) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
    <script>
        // Die eingegebenen Namen werden beim Klick an das Spiel übergeben
        (function () {
            var felder = document.querySelectorAll('#namen input');
            document.querySelectorAll('a.mehrere').forEach(function (a) {
                a.addEventListener('click', function (e) {
                    var namen = [];
                    felder.forEach(function (f) { if (f.value.trim() !== '') namen.push(f.value.trim()); });
                    if (namen.length) {
                        e.preventDefault();
                        location.href = a.dataset.basis + '?n=' + encodeURIComponent(namen.join(','));
                    }
                });
            });
        })();
    </script>
</body>
</html>
<!-- Version 1.0 -->
