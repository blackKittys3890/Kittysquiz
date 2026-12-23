<?php
// Version 1.0
// Fehler melden: jeder eingeloggte Nutzer (auch Testkonten) kann einen Fehler mit Beschreibung melden.
// Die Berichte sieht der Entwickler-Bereich (dev.php).
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function bm_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$user = $_SESSION['discord_user'] ?? null;
if (!$user || is_guest()) { header('Location: /index.php'); exit; }
if (empty($_SESSION['bm_csrf'])) $_SESSION['bm_csrf'] = bin2hex(random_bytes(16));

$msg = '';
$ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['bm_csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sitzung abgelaufen. Bitte Seite neu laden.');
        $text = trim((string)($_POST['text'] ?? ''));
        $room = strtoupper(trim((string)($_POST['room'] ?? '')));
        $page = trim((string)($_POST['page'] ?? ''));
        if ($text === '' || mb_strlen($text) > 2000) throw new RuntimeException('Bitte beschreiben, was passiert ist (höchstens 2000 Zeichen).');
        if (mb_strlen($room) > 20 || mb_strlen($page) > 255) throw new RuntimeException('Raumcode oder Seite ist zu lang.');
        db()->prepare('INSERT INTO kr_bug_reports (reporter_key, room_code, page, text) VALUES (?, ?, ?, ?)')
            ->execute([(string)$user['id'], $room !== '' ? $room : null, $page !== '' ? $page : null, $text]);
        $msg = 'Danke, der Fehler ist gemeldet.';
        $ok = true;
    } catch (Throwable $e) {
        $msg = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fehler melden – <?= bm_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 620px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.5; }
        h1 { margin-top: 0; }
        .muted { opacity: .7; font-size: 14px; }
        .flash { font-weight: bold; color: <?= $ok ? '#9ff0ff' : '#ff8fa6' ?>; }
        input[type=text], textarea { width: 100%; padding: 10px; border-radius: 10px; border: none; font: inherit; background: #3b2a6b; color: #fff; box-sizing: border-box; margin-top: 6px; }
        textarea { min-height: 140px; }
        label { display: block; margin-top: 12px; }
        button { padding: 10px 16px; border: none; border-radius: 10px; background: #3ddbc4; color: #1d1b3a; font-weight: bold; cursor: pointer; margin-top: 12px; }
    </style>
</head>
<body>
<div class="card">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a></p>
    <h1>Fehler melden</h1>
    <p class="muted">Beschreib möglichst genau, was du gemacht hast und was passiert ist. Raumcode und Seite helfen beim Nachvollziehen.</p>
    <?php if ($msg): ?><p class="flash"><?= bm_h($msg) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= bm_h($_SESSION['bm_csrf']) ?>">
        <label>Was ist passiert?<textarea name="text" maxlength="2000" required></textarea></label>
        <label>Raumcode (optional)<input type="text" name="room" maxlength="20"></label>
        <label>Seite (optional, z. B. board.php)<input type="text" name="page" maxlength="255"></label>
        <button type="submit">Absenden</button>
    </form>
</div>
</body>
</html>
<!-- Version 1.0 -->
