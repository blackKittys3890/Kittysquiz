<?php
// Version 1.2
// Höher oder tiefer für mehrere Spieler. Der Gastgeber startet die Runde, alle tippen, beim Aufdecken gibt es Punkte.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'higher_lower')")->execute([$code, $me]);
    header('Location: /modes/higher_lower/raum.php?code=' . $code);
    exit;
}
$st = db()->prepare('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) { http_response_code(404); echo 'Raum nicht gefunden.'; exit; }
db()->prepare('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()')
    ->execute([$room['id'], $me, $user['name'] ?? ($user['username'] ?? ''), $user['avatar'] ?? null]);
$isHost = (string)$room['host_id'] === $me;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Höher oder tiefer (Raum) – KittysQuiz</title>
    <link rel="stylesheet" href="/css/higher_lower.css?v=1">
    <link rel="stylesheet" href="/css/theme.css?v=1">
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <?php require_once dirname(__DIR__) . '/mode_redirect.php'; echo mode_redirect_script('higher_lower'); ?>
    <h1>Höher oder tiefer <span class="code"><?= htmlspecialchars($code) ?></span></h1>
    <p class="hl-info">Lade Freunde mit diesem Code ein. Alle tippen, ob der zweite Wert höher oder tiefer liegt.</p>
    <div class="hl-karten">
        <div class="hl-karte" id="hrA"></div>
        <div class="hl-karte" id="hrB"></div>
    </div>
    <p class="hl-info" id="hrInfo"></p>
    <div class="hl-knoepfe">
        <button class="hl-btn" id="hrHoeher" type="button">⬆ Höher</button>
        <button class="hl-btn" id="hrTiefer" type="button">⬇ Tiefer</button>
    </div>
    <?php if ($isHost): ?>
        <div class="hl-knoepfe">
            <button class="hl-btn grau" id="hrNeu" type="button">▶ Neue Runde</button>
            <button class="hl-btn grau" id="hrAuf" type="button">Aufdecken</button>
        </div>
    <?php endif; ?>
    <div class="hl-karte" style="margin:20px auto;max-width:520px">
        <h2>Spieler und Punkte</h2>
        <div id="hrSpieler"></div>
    </div>
    <script>
        const HR_CODE = <?= json_encode($code) ?>;
        const HR_HOST = <?= json_encode($isHost) ?>;
    </script>
    <script src="/js/higher_lower_raum.js?v=1"></script>
</body>
</html>
<!-- Version 1.1 -->
