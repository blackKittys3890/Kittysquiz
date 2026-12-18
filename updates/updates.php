<?php
require_once __DIR__ . '/tz_lib.php';
// Version 1.4
// Öffentliche Updates-Seite (Blog). Beiträge schreibt der Admin in updates_admin.php.
// Reaktions-Buttons: nur für eingeloggte Nutzer, ein Klick pro Emoji, nochmal klicken nimmt die Reaktion zurück.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';

function up_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

const UP_REACTIONS = ['👍', '🔥', '😂', '😮', '❤️'];

$user = $_SESSION['discord_user'] ?? null;
$userKey = $user ? (string)$user['id'] : '';
if (empty($_SESSION['up_csrf'])) $_SESSION['up_csrf'] = bin2hex(random_bytes(16));

// Reaktion setzen oder entfernen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'react') {
    $uid = (int)($_POST['id'] ?? 0);
    $emoji = (string)($_POST['emoji'] ?? '');
    if ($user && hash_equals($_SESSION['up_csrf'], (string)($_POST['csrf'] ?? '')) && $uid > 0 && in_array($emoji, UP_REACTIONS, true)) {
        try {
            $del = db()->prepare('DELETE FROM kr_update_reactions WHERE update_id = ? AND user_key = ? AND emoji = ?');
            $del->execute([$uid, $userKey, $emoji]);
            if ($del->rowCount() === 0) {
                db()->prepare('INSERT IGNORE INTO kr_update_reactions (update_id, user_key, emoji) VALUES (?, ?, ?)')
                    ->execute([$uid, $userKey, $emoji]);
            }
        } catch (Throwable $e) {
            // Tabelle fehlt oder Fehler: Seite trotzdem anzeigen
        }
    }
    header('Location: /updates/updates.php#u' . $uid);
    exit;
}

$rows = db()->query('SELECT id, title, body, created_at FROM kr_updates ORDER BY created_at DESC, id DESC LIMIT 100')->fetchAll();

// Reaktionen laden (fehlende Tabelle darf die Seite nicht kaputt machen)
$counts = [];
$mine = [];
$reactOk = true;
try {
    foreach (db()->query('SELECT update_id, emoji, COUNT(*) AS c FROM kr_update_reactions GROUP BY update_id, emoji')->fetchAll() as $r) {
        $counts[(int)$r['update_id']][$r['emoji']] = (int)$r['c'];
    }
    if ($userKey !== '') {
        $st = db()->prepare('SELECT update_id, emoji FROM kr_update_reactions WHERE user_key = ?');
        $st->execute([$userKey]);
        foreach ($st->fetchAll() as $r) {
            $mine[(int)$r['update_id']][$r['emoji']] = true;
        }
    }
} catch (Throwable $e) {
    $reactOk = false;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<?= kr_tz_script() ?>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Updates – <?= up_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 700px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.6; }
        h1 { margin-top: 0; }
        .post { border-top: 1px solid rgba(255,255,255,.12); padding-top: 18px; margin-top: 18px; }
        .post h2 { font-size: 20px; color: #ffd23f; margin: 0 0 4px; }
        .date { opacity: .65; font-size: 14px; }
        .body { margin-top: 10px; overflow-wrap: anywhere; }
        .muted { opacity: .7; font-size: 14px; }
        .reacts { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
        .reacts form { margin: 0; }
        .reacts button { background: rgba(255,255,255,.08); color: #fff; border: 1px solid rgba(255,255,255,.18);
            border-radius: 999px; padding: 4px 10px; font: inherit; cursor: pointer; }
        .reacts button.on { background: rgba(159,240,255,.25); border-color: #9ff0ff; }
        .reacts button:disabled { opacity: .5; cursor: default; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/index.php">← Zurück zur Startseite</a> · <a href="/changelog.php">Changelog</a></p>
        <h1>Updates</h1>
        <p class="muted">Neuigkeiten rund um KittysQuiz.</p>

        <?php if (!$rows): ?>
            <p>Noch keine Updates.</p>
        <?php endif; ?>

        <?php foreach ($rows as $r): $uid = (int)$r['id']; ?>
            <article class="post" id="u<?= $uid ?>">
                <h2><?= up_h($r['title']) ?></h2>
                <div class="date"><?= up_h(kr_zeit((string)$r['created_at'], 'd.m.Y, H:i')) ?> Uhr</div>
                <div class="body"><?= nl2br(up_h($r['body'])) ?></div>

                <?php if ($reactOk): ?>
                    <div class="reacts">
                        <?php foreach (UP_REACTIONS as $emoji):
                            $n = $counts[$uid][$emoji] ?? 0;
                            $on = !empty($mine[$uid][$emoji]);
                        ?>
                            <?php if ($user): ?>
                                <form method="post" action="/updates/updates.php">
                                    <input type="hidden" name="action" value="react">
                                    <input type="hidden" name="csrf" value="<?= up_h($_SESSION['up_csrf']) ?>">
                                    <input type="hidden" name="id" value="<?= $uid ?>">
                                    <input type="hidden" name="emoji" value="<?= up_h($emoji) ?>">
                                    <button type="submit" class="<?= $on ? 'on' : '' ?>"><?= up_h($emoji) ?> <?= $n ?: '' ?></button>
                                </form>
                            <?php else: ?>
                                <button type="button" disabled><?= up_h($emoji) ?> <?= $n ?: '' ?></button>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        <?php if ($rows && !$user): ?>
            <p class="muted">Zum Reagieren bitte einloggen.</p>
        <?php endif; ?>
    </div>
</body>
</html>
<!-- Version 1.2 -->