<?php
// Version 1.8
// Activity-Modus für mehrere Spieler: Ein Spieler zeichnet, pantomimt oder beschreibt, die anderen raten.
// Ohne Code wird ein neuer Raum angelegt. Der Host startet die Runden und vergibt die Treffer.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if ($code === '') {
    $code = strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
    db()->prepare("INSERT INTO kr_rooms (code, host_id, mode) VALUES (?, ?, 'aktivitaet')")->execute([$code, $me]);
    header('Location: /modes/aktivitaet/raum.php?code=' . $code);
    exit;
}

$st = db()->prepare('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) {
    http_response_code(404);
    echo 'Raum nicht gefunden.';
    exit;
}
db()->prepare('INSERT INTO kr_room_players (room_id, discord_id, username, avatar, team_id, last_seen)
    VALUES (?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), last_seen = NOW()')
    ->execute([$room['id'], $me, $user['name'] ?? ($user['username'] ?? ''), $user['avatar'] ?? null]);
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activity-Raum <?= htmlspecialchars($code) ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/aktivitaet.css?v=4">
    <link rel="stylesheet" href="/css/theme.css?v=1">
</head>
<body>
    <?php require dirname(__DIR__) . '/lobby_button.php'; ?>
    <?php require dirname(__DIR__) . '/host_menu.php'; ?>
    <?php require_once dirname(__DIR__) . '/mode_redirect.php'; echo mode_redirect_script('aktivitaet'); ?>
    <?php require dirname(__DIR__, 2) . '/modus_auswahl.php'; ?>
    <h1>Activity-Raum <span class="code"><?= htmlspecialchars($code) ?></span></h1>
    <div id="rdRunde" class="akt-kategorie"></div>
    <div class="akt-buehne">
        <div class="akt-spalte" id="rdLinks"></div>
        <div class="akt-mitte">
            <div id="rdZeit" class="akt-zeit"></div>
            <div id="rdArt" class="akt-art"></div>
            <div id="rdDran" class="akt-dran"></div>
            <div id="rdCam" class="akt-cam"></div>
            <canvas id="rdBoard" class="akt-board" style="display:none"></canvas>
            <div id="rdWerkzeug" class="akt-werkzeug" style="display:none">
                <button type="button" data-farbe="#ffffff" style="background:#fff">&nbsp;</button>
                <button type="button" data-farbe="#ffd166" style="background:#ffd166">&nbsp;</button>
                <button type="button" data-farbe="#ef476f" style="background:#ef476f">&nbsp;</button>
                <button type="button" data-farbe="#06d6a0" style="background:#06d6a0">&nbsp;</button>
                <button type="button" data-farbe="#118ab2" style="background:#118ab2">&nbsp;</button>
                <button type="button" id="rdLoeschen" class="grau">Löschen</button>
            </div>
            <div id="rdBegriff" class="akt-begriff"></div>
            <div id="rdTabu" class="akt-tabu"></div>
            <div id="rdInfo" class="akt-info"></div>
            <div id="krBar" class="akt-knoepfe"></div>
            <?php if ($isHost): ?>
                <div class="akt-knoepfe">
                    <button type="button" id="rdNeu">▶ Neue Runde</button>
                    <button type="button" class="grau" id="rdEnde">Runde beenden</button>
                </div>
            <?php endif; ?>
        </div>
        <div class="akt-spalte" id="rdRechts"></div>
    </div>
    <div id="rdSpieler" class="akt-hidden"></div>
    <script>
        const RD_CODE = <?= json_encode($code) ?>;
        const RD_HOST = <?= json_encode($isHost) ?>;
        const RD_ME = <?= json_encode($me) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.js"></script>
    <script src="/js/aktivitaet_raum.js?v=7"></script>
</body>
</html>
<!-- Version 1.4 -->
