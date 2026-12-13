<?php
// Version 1.1
// Tägliche Mathe-Aufgaben: fünf Aufgaben pro Tag, für alle gleich. Nur ein Versuch pro Tag.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once __DIR__ . '/daily_lib.php';
require_once dirname(__DIR__) . '/achievements_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];
daily_schema();

// Gleiche Aufgaben für alle: der Zufall wird aus dem Datum gesetzt.
function mathe_aufgaben(string $datum): array
{
    mt_srand((int)crc32('mathe-' . $datum));
    $aufgaben = [];
    for ($i = 0; $i < 5; $i++) {
        $art = mt_rand(0, 2);
        if ($art === 0) {
            $a = mt_rand(12, 99); $b = mt_rand(12, 99);
            $aufgaben[] = ['text' => "$a + $b", 'ergebnis' => $a + $b];
        } elseif ($art === 1) {
            $a = mt_rand(40, 199); $b = mt_rand(10, $a - 5);
            $aufgaben[] = ['text' => "$a − $b", 'ergebnis' => $a - $b];
        } else {
            $a = mt_rand(3, 12); $b = mt_rand(3, 12);
            $aufgaben[] = ['text' => "$a × $b", 'ergebnis' => $a * $b];
        }
    }
    mt_srand();
    return $aufgaben;
}

$heute = daily_heute();
$aufgaben = mathe_aufgaben($heute);
$zeile = daily_hole($me, 'mathe');
$fertig = $zeile ? (bool)$zeile['fertig'] : false;
$daten = $zeile ? (json_decode((string)$zeile['daten'], true) ?: []) : [];
$punkte = $zeile ? (int)$zeile['punkte'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$fertig) {
    $antworten = [];
    $richtig = 0;
    foreach ($aufgaben as $n => $aufgabe) {
        $eingabe = trim((string)($_POST['a'][$n] ?? ''));
        $zahl = preg_match('/^-?\d{1,6}$/', $eingabe) ? (int)$eingabe : null;
        $antworten[] = $zahl;
        if ($zahl === $aufgabe['ergebnis']) $richtig++;
    }
    // Jede richtige Aufgabe bringt 2 Punkte, insgesamt 10
    daily_speichern($me, 'mathe', json_encode(['antworten' => $antworten], JSON_UNESCAPED_UNICODE), $richtig * 2, true);
    achievement_check_daily($me);
    header('Location: /daily/mathe.php'); exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Mathe – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 420px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        .aufgabe { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 12px 0; font-size: 20px; }
        .aufgabe input { width: 110px; font-size: 20px; padding: 8px; border-radius: 10px; border: 2px solid #ffd23f; background: #14101f; color: #fff; text-align: center; }
        .richtig { color: #7dffa0; } .falsch { color: #ff8a8a; }
        button { margin-top: 14px; padding: 12px 26px; border: 0; border-radius: 999px; font-weight: 700; font-size: 16px; background: #ffd23f; color: #2a1b00; cursor: pointer; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/daily/index.php">← Tägliche Spiele</a> · <a href="/lobby.php">Lobby</a></p>
        <h1>Mathe</h1>
        <p>Tag <?= htmlspecialchars($heute) ?> · 5 Aufgaben, jede richtige bringt 2 Punkte. Du hast nur einen Versuch pro Tag.</p>

        <?php if ($fertig): ?>
            <p><strong><?= $punkte ?> von 10 Punkten</strong></p>
            <?php foreach ($aufgaben as $n => $aufgabe):
                $antwort = $daten['antworten'][$n] ?? null;
                $ok = $antwort === $aufgabe['ergebnis']; ?>
                <div class="aufgabe">
                    <span><?= htmlspecialchars($aufgabe['text']) ?> =</span>
                    <span class="<?= $ok ? 'richtig' : 'falsch' ?>">
                        <?= $antwort === null ? '–' : (int)$antwort ?><?= $ok ? '' : ' (richtig: ' . $aufgabe['ergebnis'] . ')' ?>
                    </span>
                </div>
            <?php endforeach; ?>
            <p>Morgen gibt es neue Aufgaben.</p>
        <?php else: ?>
            <form method="post">
                <?php foreach ($aufgaben as $n => $aufgabe): ?>
                    <div class="aufgabe">
                        <span><?= htmlspecialchars($aufgabe['text']) ?> =</span>
                        <input type="text" inputmode="numeric" name="a[<?= $n ?>]" autocomplete="off" required>
                    </div>
                <?php endforeach; ?>
                <button type="submit">Abgeben</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
