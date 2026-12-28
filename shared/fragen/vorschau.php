<?php
// Version 1.0
// Öffentliche Vorschau einer Kategorie (Teil-Link). Zeigt Titel und Fragen, aber keine Antworten.
// Kopieren braucht einen Login und läuft über fragen.php (Aktion copy_category).
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

function vp_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$user = $_SESSION['discord_user'] ?? null;
$loggedIn = $user && !is_guest();
$catId = (int)($_GET['cat'] ?? 0);

$cat = null;
$questions = [];
if ($catId > 0) {
    $st = db()->prepare('SELECT c.id, c.name, c.owner_id, COUNT(q.id) AS qcount
        FROM kr_categories c LEFT JOIN kr_questions q ON q.category_id = c.id
        WHERE c.id = ? GROUP BY c.id, c.name, c.owner_id');
    $st->execute([$catId]);
    $cat = $st->fetch() ?: null;
    if ($cat) {
        // Nur Punkte und Fragetext, bewusst ohne Antwort und ohne Bild
        $st = db()->prepare('SELECT points, question FROM kr_questions WHERE category_id = ? ORDER BY points, id');
        $st->execute([$catId]);
        $questions = $st->fetchAll();
    }
}
$isOwner = $cat && $user && (string)$cat['owner_id'] === (string)$user['id'];
$shareUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'kittysquiz.app') . '/shared/fragen/vorschau.php?cat=' . $catId;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vorschau – <?= vp_h($cat ? $cat['name'] : 'Kategorie') ?> – <?= vp_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 700px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.6; }
        h1 { margin-top: 0; }
        .muted { opacity: .7; font-size: 14px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        td, th { text-align: left; padding: 8px; border-bottom: 1px solid rgba(255,255,255,.12); vertical-align: top; }
        td.p { width: 70px; font-weight: bold; color: #ffd23f; }
        .share { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
        .share input { flex: 1; min-width: 220px; padding: 10px; border-radius: 10px; border: none; background: #3b2a6b; color: #fff; font: inherit; }
        button, .btn { padding: 10px 16px; border: none; border-radius: 10px; background: #3ddbc4; color: #1d1b3a; font-weight: bold; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-ghost { background: rgba(255,255,255,.1); color: #fff; }
    </style>
</head>
<body>
<div class="card">
    <?php if (!$cat): ?>
        <h1>Kategorie nicht gefunden</h1>
        <p class="muted">Der Link ist vielleicht falsch oder die Kategorie wurde gelöscht.</p>
        <p><a href="/index.php">← Startseite</a></p>
    <?php else: ?>
        <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
        <h1><?= vp_h($cat['name']) ?></h1>
        <p class="muted"><?= (int)$cat['qcount'] ?> Fragen. Antworten werden hier nicht gezeigt.</p>

        <?php if (!$questions): ?>
            <p>Diese Kategorie hat noch keine Fragen.</p>
        <?php else: ?>
            <table>
                <tr><th>Punkte</th><th>Frage</th></tr>
                <?php foreach ($questions as $q): ?>
                    <tr>
                        <td class="p"><?= (int)$q['points'] ?></td>
                        <td><?= nl2br(vp_h($q['question'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <?php if ($isOwner): ?>
            <p class="muted" style="margin-top:14px;">Das ist deine Kategorie. Du kannst sie hier nicht kopieren, aber den Link teilen:</p>
        <?php endif; ?>

        <div class="share">
            <input type="text" readonly value="<?= vp_h($shareUrl) ?>" onclick="this.select()">
        </div>

        <?php if (!$isOwner && $cat): ?>
            <p style="margin-top:16px;">
                <?php if ($loggedIn): ?>
                    <form method="post" action="/shared/fragen/fragen.php">
                        <input type="hidden" name="action" value="copy_category">
                        <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
                        <button type="submit">Kategorie in meine Liste kopieren</button>
                    </form>
                <?php else: ?>
                    <a class="btn" href="/index.php">Zum Kopieren bitte einloggen</a>
                <?php endif; ?>
            </p>
        <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
<!-- Version 1.0 -->
