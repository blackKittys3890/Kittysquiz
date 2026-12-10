<?php
// Version 1.1
// Kurze Einführung für Neulinge: was die Modi sind und wie Punkte funktionieren.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function hi_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
$user = $_SESSION['discord_user'] ?? null;
$back = $user ? '/lobby.php' : '/index.php';
?>
<!DOCTYPE html>
<html lang="de">
<head><?php require_once __DIR__ . "/seo_lib.php"; ks_seo_head(); ?>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hilfe – <?= hi_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 720px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.6; }
        h1 { margin-top: 0; }
        h2 { color: #ffd23f; font-size: 20px; margin-top: 26px; }
        .mode { border-top: 1px solid rgba(255,255,255,.12); padding-top: 12px; margin-top: 12px; }
        .muted { opacity: .7; font-size: 14px; }
    </style>
</head>
<body>
<div class="card">
    <p><a href="<?= hi_h($back) ?>">← Zurück</a></p>
    <h1>Hilfe für Neulinge</h1>
    <p>Bei KittysQuiz spielt man Quiz-Runden mit Freunden oder der Klasse. Der Host legt einen Raum an, die Mitspieler treten mit dem Code bei. Hier eine kurze Übersicht.</p>

    <h2>So funktioniert eine Runde</h2>
    <ul>
        <li>Der Host wählt eine Frage aus einer Kategorie. Jede Frage hat einen Punktwert, zum Beispiel 100 oder 500.</li>
        <li>Wer zuerst buzzert, darf antworten. Bei richtiger Antwort gibt es die Punkte der Frage.</li>
        <li>Am Ende gewinnt das Team mit den meisten Punkten.</li>
    </ul>

    <h2>Die Modi</h2>
    <div class="mode">
        <strong>Punkte-Board</strong><br>
        Das klassische Spiel mit einem Raster aus Kategorien und Punktwerten. Die Runde endet, wenn alle Felder gespielt sind.
    </div>
    <div class="mode">
        <strong>Schnellmodus</strong><br>
        Eine einzige, kurze Runde auf dem Punkte-Board mit wenigen Punktwerten. Gut zum Aufwärmen.
    </div>
    <div class="mode">
        <strong>Herzen</strong><br>
        Ein Modus mit Leben. Die genauen Regeln siehst du im Raum, sobald das Spiel läuft.
    </div>
    <div class="mode">
        <strong>Eingestuhlt</strong><br>
        Ein Modus, in dem die Spieler gemeinsam vorankommen. Die Regeln erklärt der Raum beim Spielen.
    </div>
    <div class="mode">
        <strong>Dumm drauf</strong><br>
        Ein schneller Modus mit Buzzer. Die Regeln erklärt der Raum beim Spielen.
    </div>

    <h2>Konto oder Gast</h2>
    <p>Mit einem Konto (Discord oder Google) bekommst du ein Profil mit Abzeichen und Statistik. Als Gast kannst du mitspielen, aber deine Ergebnisse werden nicht in der Spielhistorie gespeichert.</p>

    <h2>Eigene Fragen</h2>
    <p>Unter „Kategorien &amp; Fragen“ legst du eigene Kategorien an oder kopierst fremde über den Teil-Link. Fragen kannst du auch per KI erstellen lassen, dafür hinterlegst du deinen eigenen Schlüssel im Profil.</p>

    <p class="muted">Fragen? Melde dich über die Kontaktseite. Etwas funktioniert nicht? <a href="/bug_melden.php">Fehler melden</a>.</p>
</div>
</body>
</html>
<!-- Version 1.0 -->
