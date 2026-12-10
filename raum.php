<?php
// Version 4.2
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/rate_lib.php';
require_once __DIR__ . "/seo_lib.php";

$user = $_SESSION['discord_user'] ?? null;
if (!$user) {
    header('Location: index.php');
    exit;
}

$code = strtoupper($_GET['code'] ?? '');
// Raumcode-Raten bremsen: höchstens 300 Aufrufe pro IP in 10 Minuten (großzügig, Schul-WLAN teilt sich eine IP)
if ($code !== '' && !rate_hit('raum:ip:' . rate_ip(), 300, 600)) {
    http_response_code(429);
    exit('Zu viele Versuche. Bitte warte ein paar Minuten.');
}
$stmt = db()->prepare('SELECT id FROM kr_rooms WHERE code = ?');
$stmt->execute([$code]);
if (!$stmt->fetch()) {
    ks_not_found('Raum nicht gefunden. <a href="lobby.php">Zurück</a>');
}

// Direkt aufs Spielfeld, dort wird der Spieler eingetragen
header('Location: /modes/board/board.php?code=' . urlencode($code));
exit;
// Version 4.1
