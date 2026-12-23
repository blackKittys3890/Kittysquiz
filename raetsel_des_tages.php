<?php
// Version 1.2
// Rätsel des Tages: eine feste Frage pro Tag (für alle gleich), jeder Spieler darf einmal antworten.
// Punkte = Punktwert der Frage bei richtiger Antwort. Darunter die Wochen-Rangliste.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function rd_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Normalisieren: Groß/Klein, Leerzeichen und Satzzeichen am Rand ignorieren
function rd_norm(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = preg_replace('/\s+/u', ' ', $s);
    return trim((string)$s, " .!?,;:\"'");
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];
$isGuest = str_starts_with($me, 'guest_');

if (empty($_SESSION['rd_csrf'])) $_SESSION['rd_csrf'] = bin2hex(random_bytes(16));

$tz = new DateTimeZone('Europe/Berlin');
$today = (new DateTime('now', $tz))->format('Y-m-d');

// Tagesfrage: für alle gleich, wechselt jeden Tag (Index aus dem Datum)
$count = (int)db()->query('SELECT COUNT(*) FROM kr_questions')->fetchColumn();
$question = null;
if ($count > 0) {
    $idx = crc32($today) % $count;
    $stmt = db()->prepare('SELECT id, points, question, answer, image_url FROM kr_questions ORDER BY id LIMIT 1 OFFSET ' . (int)$idx);
    $stmt->execute();
    $question = $stmt->fetch() ?: null;
}

$message = '';
$myRow = null;

// Antwort abgeben (einmal pro Tag)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'answer') {
    if (!hash_equals($_SESSION['rd_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $message = 'Sitzung abgelaufen. Bitte Seite neu laden.';
    } elseif (!$question) {
        $message = 'Heute gibt es noch kein Rätsel.';
    } elseif ($isGuest) {
        $message = 'Gäste können nicht mitmachen. Bitte einloggen.';
    } else {
        $st = db()->prepare('SELECT 1 FROM kr_daily_answers WHERE user_key = ? AND day = ?');
        $st->execute([$me, $today]);
        if ($st->fetchColumn()) {
            $message = 'Du hast heute schon geantwortet.';
        } else {
            $given = (string)($_POST['antwort'] ?? '');
            $ok = $given !== '' && rd_norm($given) === rd_norm((string)$question['answer']);
            $pts = $ok ? (int)$question['points'] : 0;
            db()->prepare('INSERT INTO kr_daily_answers (user_key, day, question_id, correct, points) VALUES (?, ?, ?, ?, ?)')
                ->execute([$me, $today, (int)$question['id'], $ok ? 1 : 0, $pts]);
            $message = $ok ? 'Richtig! +' . $pts . ' Punkte.' : 'Leider falsch. Morgen gibt es ein neues Rätsel.';
        }
    }
}

// Eigene Antwort von heute
if ($question) {
    $st = db()->prepare('SELECT correct, points FROM kr_daily_answers WHERE user_key = ? AND day = ?');
    $st->execute([$me, $today]);
    $myRow = $st->fetch() ?: null;
}

// Wochen-Rangliste (Montag bis Sonntag, deutsche Zeit)
$weekStart = (new DateTime('monday this week', $tz))->format('Y-m-d');
$ranking = [];
$st = db()->prepare("
    SELECT a.user_key, SUM(a.points) AS pts, COUNT(*) AS played,
           COALESCE(NULLIF(p.display_name, ''), 'Spieler') AS name
    FROM kr_daily_answers a
    LEFT JOIN kr_profiles p ON p.user_key COLLATE utf8mb4_unicode_ci = a.user_key COLLATE utf8mb4_unicode_ci
    WHERE a.day >= ? AND LEFT(a.user_key, 6) <> 'guest_'
    GROUP BY a.user_key, p.display_name
    ORDER BY pts DESC, played ASC
    LIMIT 20
");
$st->execute([$weekStart]);
$ranking = $st->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rätsel des Tages – <?= rd_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 700px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.6; }
        h1 { margin-top: 0; }
        h2 { font-size: 20px; color: #ffd23f; margin-top: 28px; }
        .muted { opacity: .7; font-size: 14px; }
        .frage { font-size: 20px; margin: 14px 0; overflow-wrap: anywhere; }
        .pts { display: inline-block; background: #ffd23f; color: #1d1b3a; font-weight: bold; border-radius: 999px; padding: 2px 10px; }
        form.antwort { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px; }
        input[type=text] { flex: 1; min-width: 180px; padding: 10px; border-radius: 10px; border: none; font: inherit; background: #3b2a6b; color: #fff; }
        button { padding: 10px 16px; border: none; border-radius: 10px; background: #3ddbc4; color: #1d1b3a; font-weight: bold; cursor: pointer; }
        .msg { color: #9ff0ff; font-weight: bold; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        td, th { text-align: left; padding: 8px; border-bottom: 1px solid rgba(255,255,255,.12); }
        td.n { width: 40px; }
    </style>
</head>
<body>
<div class="card">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Rätsel des Tages</h1>
    <p class="muted"><?= rd_h((new DateTime($today, $tz))->format('d.m.Y')) ?> · Ein Versuch pro Tag</p>

    <?php if (!$question): ?>
        <p>Heute gibt es noch kein Rätsel.</p>
    <?php else: ?>
        <p class="frage"><?= nl2br(rd_h($question['question'])) ?></p>
        <?php $bild = trim((string)($question['image_url'] ?? '')); if ($bild !== '' && !preg_match('#^(javascript|data):#i', $bild)): ?>
        <p><img src="<?= rd_h($bild) ?>" alt="Bild zur Frage" style="max-width:100%;border-radius:12px;margin:8px 0"></p>
        <?php endif; ?>
        <p><span class="pts"><?= (int)$question['points'] ?> Punkte</span></p>

        <?php if ($message): ?><p class="msg"><?= rd_h($message) ?></p><?php endif; ?>

        <?php if ($myRow): ?>
            <p class="muted">Du hast heute schon geantwortet<?= (int)$myRow['correct'] ? ' (richtig, +' . (int)$myRow['points'] . ')' : '' ?>.</p>
        <?php elseif ($isGuest): ?>
            <p class="muted">Zum Mitmachen bitte einloggen.</p>
        <?php else: ?>
            <form class="antwort" method="post">
                <input type="hidden" name="action" value="answer">
                <input type="hidden" name="csrf" value="<?= rd_h($_SESSION['rd_csrf']) ?>">
                <input type="text" name="antwort" maxlength="200" placeholder="Deine Antwort" autocomplete="off" required>
                <button type="submit">Abschicken</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <h2>Wochen-Rangliste</h2>
    <p class="muted">Diese Woche (Montag bis Sonntag). Die Top 20.</p>
    <?php if (!$ranking): ?>
        <p>Noch niemand hat diese Woche Punkte gesammelt.</p>
    <?php else: ?>
        <table>
            <tr><th class="n">#</th><th>Spieler</th><th>Punkte</th><th>Rätsel</th></tr>
            <?php foreach ($ranking as $i => $r): ?>
                <tr>
                    <td class="n"><?= $i + 1 ?></td>
                    <td><?= rd_h($r['name']) ?></td>
                    <td><?= (int)$r['pts'] ?></td>
                    <td><?= (int)$r['played'] ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>
</body>
</html>
<!-- Version 1.2 -->
