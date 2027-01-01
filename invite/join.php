<?php
// Version 1.3
// Link aus der Einladung: leitet nach dem Login in den richtigen Modus.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
remember_restore();

$code = strtoupper(trim($_GET['code'] ?? ''));
$user = $_SESSION['discord_user'] ?? null;

if (!$user) {
    // Nicht angemeldet: zuerst anmelden, danach wieder hierher
    $_SESSION['after_login'] = '/invite/join.php?code=' . urlencode($code);
    header('Location: /index.php');
    exit;
}

$st = db()->prepare('SELECT mode FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$mode = $st->fetchColumn();
if ($mode === false) {
    echo 'Dieser Raum existiert nicht mehr. <a href="/lobby.php">Zur Lobby</a>';
    exit;
}

if (!mode_selectable((string)$mode)) {
    echo 'Dieser Spielmodus ist gerade nicht verfügbar. <a href="/lobby.php">Zur Lobby</a>';
    exit;
}

$pages = [
    'points' => '/modes/board/board.php',
    'hearts' => '/modes/herzen/herzen.php',
    'last_man_standing' => '/modes/last_man_standing/lms.php',
    'eingestuhlt' => '/modes/eingestuhlt/eingestuhlt.php',
    'dumm_drauf' => '/modes/dumm_drauf/dumm_drauf.php',
    'werwolf' => '/modes/werwolf/werwolf.php',
    'higher_lower' => '/modes/higher_lower/raum.php',
    'aktivitaet' => '/modes/aktivitaet/raum.php',
    'stadt_land_fluss' => '/modes/stadt_land_fluss/slf.php',
    'montagsmaler' => '/modes/montagsmaler/mm.php',
];
header('Location: ' . ($pages[$mode] ?? $pages['points']) . '?code=' . urlencode($code));
exit;
// Version 1.3
