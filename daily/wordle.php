<?php
// Version 1.1
// Tägliches Wort-Rätsel: ein Wort pro Tag für alle, 6 Versuche. Jeder Tag gilt nur einmal.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once __DIR__ . '/daily_lib.php';
require_once dirname(__DIR__) . '/achievements_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];
daily_schema();

// Lösungswörter (5 Buchstaben, ohne Umlaute). Jeden Tag ein anderes, für alle gleich.
const WORDLE_WORTE = ['ANKER','APFEL','BEERE','BLUME','BRIEF','DRUCK','EICHE','ENGEL','FEUER','FLUSS',
    'FRAGE','GEBET','HAFEN','INSEL','KERZE','KNOPF','LEUTE','MAUER','MOTOR','NACHT','OASEN','PFERD',
    'RADIO','REGEN','SALAT','SONNE','STERN','TIGER','TRAUM','VOGEL','WINDE','WOLKE','ZIEGE','SCHAF'];

function wordle_wort(string $datum): string
{
    $tag = (int)floor(strtotime($datum . ' 12:00:00 UTC') / 86400);
    return WORDLE_WORTE[$tag % count(WORDLE_WORTE)];
}

// g = richtig, y = falsche Stelle, x = nicht enthalten. Doppelte Buchstaben werden korrekt gezählt.
function wordle_bewerte(string $tipp, string $ziel): array
{
    $ergebnis = array_fill(0, 5, 'x');
    $rest = [];
    for ($i = 0; $i < 5; $i++) {
        if ($tipp[$i] === $ziel[$i]) $ergebnis[$i] = 'g';
        else $rest[$ziel[$i]] = ($rest[$ziel[$i]] ?? 0) + 1;
    }
    for ($i = 0; $i < 5; $i++) {
        if ($ergebnis[$i] === 'g') continue;
        if (($rest[$tipp[$i]] ?? 0) > 0) { $ergebnis[$i] = 'y'; $rest[$tipp[$i]]--; }
    }
    return $ergebnis;
}

$heute = daily_heute();
$ziel = wordle_wort($heute);
$zeile = daily_hole($me, 'wordle');
$daten = $zeile ? (json_decode((string)$zeile['daten'], true) ?: ['tipps' => []]) : ['tipps' => []];
$fertig = $zeile ? (bool)$zeile['fertig'] : false;
$gewonnen = $fertig && in_array($ziel, $daten['tipps'], true);
$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$fertig && isset($_POST['tipp'])) {
    $tipp = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)$_POST['tipp']));
    if (strlen($tipp) !== 5) {
        $fehler = 'Bitte genau 5 Buchstaben eingeben.';
    } else {
        $daten['tipps'][] = $tipp;
        $geloest = $tipp === $ziel;
        $vorbei = $geloest || count($daten['tipps']) >= 6;
        $punkte = $geloest ? 7 - count($daten['tipps']) : 0;
        daily_speichern($me, 'wordle', json_encode($daten, JSON_UNESCAPED_UNICODE), $punkte, $vorbei);
        achievement_check_daily($me);
        header('Location: /daily/wordle.php'); exit;
    }
}

$tipps = $daten['tipps'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Wordle – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 420px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        .raster { display: grid; grid-template-rows: repeat(6, 1fr); gap: 6px; margin: 18px 0; }
        .reihe { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; }
        .feld { aspect-ratio: 1; display: flex; align-items: center; justify-content: center; font-size: 26px; font-weight: 800;
            border-radius: 8px; background: rgba(255,255,255,.08); border: 2px solid rgba(255,255,255,.15); }
        .g { background: #3aa655; border-color: #3aa655; }
        .y { background: #c9a227; border-color: #c9a227; }
        .x { background: #4a4a5a; border-color: #4a4a5a; }
        input[type=text] { font-size: 24px; text-transform: uppercase; letter-spacing: 6px; text-align: center; width: 60%; padding: 10px;
            border-radius: 12px; border: 2px solid #ffd23f; background: #14101f; color: #fff; }
        button { margin-top: 12px; padding: 12px 26px; border: 0; border-radius: 999px; font-weight: 700; font-size: 16px;
            background: #ffd23f; color: #2a1b00; cursor: pointer; }
        .fehler { color: #ff8a8a; margin-top: 10px; }
        .ergebnis { font-size: 18px; margin-top: 16px; line-height: 1.6; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/daily/index.php">← Tägliche Spiele</a> · <a href="/lobby.php">Lobby</a></p>
        <h1>Wordle</h1>
        <p>Tag <?= htmlspecialchars($heute) ?> · 5 Buchstaben, 6 Versuche. Jedes Wort mit 5 Buchstaben ist erlaubt.</p>

        <div class="raster">
        <?php for ($r = 0; $r < 6; $r++):
            $tipp = $tipps[$r] ?? null; ?>
            <div class="reihe">
            <?php for ($i = 0; $i < 5; $i++):
                if ($tipp === null) { echo '<div class="feld"></div>'; continue; }
                $bewertung = wordle_bewerte($tipp, $ziel);
                echo '<div class="feld ' . $bewertung[$i] . '">' . htmlspecialchars($tipp[$i]) . '</div>';
            endfor; ?>
            </div>
        <?php endfor; ?>
        </div>

        <?php if ($fertig): ?>
            <div class="ergebnis">
                <?php if ($gewonnen): ?>
                    Geschafft in <?= count($tipps) ?> von 6 Versuchen! Punkte: <?= 7 - count($tipps) ?>
                <?php else: ?>
                    Leider nicht geschafft. Das Wort war <strong><?= htmlspecialchars($ziel) ?></strong>.
                <?php endif; ?>
                <br>Morgen gibt es ein neues Wort.
            </div>
        <?php else: ?>
            <form method="post">
                <input type="text" name="tipp" maxlength="5" autocomplete="off" autocapitalize="characters" required autofocus>
                <br><button type="submit">Raten</button>
            </form>
            <?php if ($fehler !== ''): ?><div class="fehler"><?= htmlspecialchars($fehler) ?></div><?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
