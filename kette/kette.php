<?php
// Version 1.2
// Wörterkette (Solo): Jedes Wort muss mit dem letzten Buchstaben des vorherigen beginnen. 12 Sekunden pro Wort.
// Keine Wortliste: jedes Wort mit mindestens 3 Buchstaben zählt. Wiederholungen sind nicht erlaubt.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/achievements_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

const KETTE_ZEIT = 12;          // Sekunden pro Wort
const KETTE_START = ['Haus', 'Sonne', 'Engel', 'Tiger', 'Rakete', 'Garten', 'Berg', 'Apfel'];

function kette_neu(): array
{
    return [
        'letztes' => KETTE_START[array_rand(KETTE_START)],
        'verwendet' => [],
        'punkte' => 0,
        'start' => time(),
        'vorbei' => false,
    ];
}

// Groß-/Kleinschreibung und Umlaute für den Vergleich vereinheitlichen
function kette_norm(string $wort): string
{
    return mb_strtolower(trim($wort), 'UTF-8');
}

if (!isset($_SESSION['kette']) || isset($_GET['neu'])) {
    $_SESSION['kette'] = kette_neu();
    header('Location: /kette/kette.php'); exit;
}
$spiel = &$_SESSION['kette'];

// Zeit abgelaufen? Dann ist das Spiel vorbei.
if (!$spiel['vorbei'] && time() - $spiel['start'] > KETTE_ZEIT + 1) {
    $spiel['vorbei'] = true;
}

$fehler = '';
if (isset($_POST['aufgeben'])) {
    $spiel['vorbei'] = true;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$spiel['vorbei'] && !isset($_POST['aufgeben'])) {
    $eingabe = trim((string)($_POST['wort'] ?? ''));
    $ok = preg_match('/^\p{L}{3,}$/u', $eingabe) === 1;
    $erster = mb_substr(kette_norm($eingabe), 0, 1, 'UTF-8');
    $letzter = mb_substr(kette_norm($spiel['letztes']), -1, 1, 'UTF-8');
    if (!$ok) {
        $fehler = 'Mindestens 3 Buchstaben, nur Buchstaben.';
    } elseif ($erster !== $letzter) {
        $fehler = 'Das Wort muss mit „' . mb_strtoupper($letzter, 'UTF-8') . '“ beginnen.';
    } elseif (in_array(kette_norm($eingabe), $spiel['verwendet'], true)) {
        $fehler = 'Das Wort wurde schon benutzt.';
    } else {
        $spiel['verwendet'][] = kette_norm($eingabe);
        $spiel['letztes'] = $eingabe;
        $spiel['punkte']++;
        $spiel['start'] = time();
    }
    if ($fehler === '') { header('Location: /kette/kette.php'); exit; }
}

if ($spiel['vorbei'] && $spiel['punkte'] >= 10) {
    achievement_grant((string)$user['id'], 'kette_zehn');
}

$rest = max(0, KETTE_ZEIT - (time() - $spiel['start']));
$letzter = mb_strtoupper(mb_substr($spiel['letztes'], -1, 1, 'UTF-8'), 'UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Wörterkette – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 420px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        .wort { font-size: 34px; font-weight: 800; margin: 14px 0 4px; }
        .buchstabe { display: inline-block; font-size: 44px; font-weight: 900; color: #ffd23f; width: 70px; height: 70px; line-height: 70px;
            border-radius: 50%; border: 3px solid #ffd23f; margin: 8px 0; }
        .zeit { font-size: 22px; font-weight: 700; margin-top: 8px; }
        .leiste { height: 10px; background: rgba(255,255,255,.12); border-radius: 999px; overflow: hidden; margin-top: 8px; }
        .leiste div { height: 100%; background: linear-gradient(90deg, #ffd23f, #ff8a3d); width: <?= (int)round($rest / KETTE_ZEIT * 100) ?>%; }
        input[type=text] { font-size: 22px; text-align: center; width: 70%; padding: 10px; border-radius: 12px; border: 2px solid #ffd23f; background: #14101f; color: #fff; }
        button { margin: 10px 4px 0; padding: 12px 24px; border: 0; border-radius: 999px; font-weight: 700; font-size: 16px; background: #ffd23f; color: #2a1b00; cursor: pointer; }
        .aufgeben { background: rgba(255,255,255,.15); color: #fff; }
        .fehler { color: #ff8a8a; margin-top: 10px; }
        .punkte { font-size: 20px; margin-top: 6px; }
    </style>
</head>
<body>
    <div class="card">
        <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
        <h1>Wörterkette</h1>

        <?php if ($spiel['vorbei']): ?>
            <p class="punkte">Ende! Du hast <strong><?= (int)$spiel['punkte'] ?></strong> Wörter geschafft.</p>
            <p>Das letzte Wort war „<?= htmlspecialchars($spiel['letztes']) ?>“.</p>
            <p><a href="/kette/kette.php?neu=1"><button type="button">Neues Spiel</button></a></p>
        <?php else: ?>
            <p class="punkte">Punkte: <?= (int)$spiel['punkte'] ?></p>
            <p>Letztes Wort: <strong><?= htmlspecialchars($spiel['letztes']) ?></strong></p>
            <p>Dein Wort beginnt mit:</p>
            <div class="buchstabe"><?= htmlspecialchars($letzter) ?></div>

            <div class="zeit" id="zeit"><?= $rest ?> s</div>
            <div class="leiste"><div id="balken"></div></div>

            <form method="post">
                <input type="text" name="wort" autocomplete="off" autocapitalize="words" required autofocus>
                <br>
                <button type="submit">Senden</button>
                <button type="submit" name="aufgeben" value="1" class="aufgeben" formnovalidate>Aufgeben</button>
            </form>
            <?php if ($fehler !== ''): ?><div class="fehler"><?= htmlspecialchars($fehler) ?></div><?php endif; ?>

            <script>
                // Zeit läuft im Browser mit. Bei 0 wird neu geladen, dann beendet der Server das Spiel.
                (function () {
                    var rest = <?= (int)$rest ?>, gesamt = <?= KETTE_ZEIT ?>;
                    var zeit = document.getElementById('zeit'), balken = document.getElementById('balken');
                    var t = setInterval(function () {
                        rest--;
                        zeit.textContent = Math.max(rest, 0) + ' s';
                        balken.style.width = Math.max(rest / gesamt * 100, 0) + '%';
                        if (rest < 0) { clearInterval(t); location.reload(); }
                    }, 1000);
                })();
            </script>
        <?php endif; ?>
    </div>
</body>
</html>
<!-- Version 1.1 -->
