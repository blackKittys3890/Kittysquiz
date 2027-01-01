<?php
// Version 1.10
// modes/board/board_setup.php – Raum laden, Mitgliedschaft prüfen, Spieler eintragen (aus board.php ausgelagert, unverändert).
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// Version 8.46
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
require_once __DIR__ . '/teams.php';
require_once dirname(__DIR__) . '/host_settings_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

$code = strtoupper($_GET['code'] ?? $_POST['code'] ?? '');
$stmt = db()->prepare('SELECT id, code, host_id, mode, guest_token FROM kr_rooms WHERE code = ?');
$stmt->execute([$code]);
$room = $stmt->fetch();
if (!$room) die('Raum nicht gefunden. <a href="/lobby.php">Zurück</a>');
$roomId = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$user['id'], (string)$room['host_id']);
$isGuest = !empty($user['guest']);
// Gast-Link mit Geheimschlüssel: nur dieser Link lässt Gäste ins Board
$gastLink = !empty($room['guest_token'])
    ? 'https://kittysquiz.app/gast.php?code=' . urlencode((string)$room['code']) . '&t=' . urlencode((string)$room['guest_token'])
    : '';
$currentMode = $room['mode'] ?? 'points';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $newMode = $_POST['switch_mode'];
    if ($isHost && $newMode === 'werwolf' && mode_selectable('werwolf')) { db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?')->execute(['werwolf', $code]); header('Location: /modes/werwolf/werwolf.php?code=' . $code); exit; }
    if ($isHost && in_array($newMode, array_keys(hs_mode_urls()), true) && mode_selectable($newMode)) {
        db()->prepare('UPDATE kr_rooms SET mode = ? WHERE code = ?')->execute([$newMode, $code]);
        if ($newMode === 'stadt_land_fluss') { header('Location: /modes/stadt_land_fluss/slf.php?code=' . $code); exit; }
        if ($newMode === 'montagsmaler') { header('Location: /modes/montagsmaler/mm.php?code=' . $code); exit; }
        if ($newMode === 'wuerde_eher') { header('Location: /modes/wuerde_eher/wuerde_eher.php?code=' . $code); exit; }
        if ($newMode === 'zwei_wahrheiten') { header('Location: /modes/zwei_wahrheiten/zwl.php?code=' . $code); exit; }
        if ($newMode === 'kategorien_bombe') { header('Location: /modes/kategorien_bombe/kb.php?code=' . $code); exit; }
        if ($newMode === 'imposter') { header('Location: /modes/imposter/imp.php?code=' . $code); exit; }
        if ($newMode === 'stadt_land_luege') { header('Location: /modes/stadt_land_luege/slg.php?code=' . $code); exit; }
        if ($newMode === 'schaetz_imposter') { header('Location: /modes/schaetz_imposter/sch.php?code=' . $code); exit; }
        if ($newMode === 'meinungs_imposter') { header('Location: /modes/meinungs_imposter/mei.php?code=' . $code); exit; }
        if ($newMode === 'emoji_erklaerer') { header('Location: /modes/emoji_erklaerer/emo.php?code=' . $code); exit; }
        if ($newMode === 'stille_post') { header('Location: /modes/stille_post/sp.php?code=' . $code); exit; }
        if ($newMode === 'speed_kopie') { header('Location: /modes/speed_kopie/sk.php?code=' . $code); exit; }
        if ($newMode === 'schnellmodus') { db()->prepare('UPDATE kr_rooms SET board_round = 1 WHERE code = ?')->execute([$code]); }
        if ($newMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . $code); exit; }
        if ($newMode === 'last_man_standing') { header('Location: /modes/last_man_standing/lms.php?code=' . $code); exit; }
        elseif ($newMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . $code); exit; }
        elseif ($newMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . $code); exit; }
        else { header('Location: /modes/board/board.php?code=' . $code); exit; }
    }
}

if ($currentMode === 'werwolf') { header('Location: /modes/werwolf/werwolf.php?code=' . $code); exit; }
if ($currentMode === 'stadt_land_fluss') { header('Location: /modes/stadt_land_fluss/slf.php?code=' . $code); exit; }
if ($currentMode === 'montagsmaler') { header('Location: /modes/montagsmaler/mm.php?code=' . $code); exit; }
if ($currentMode === 'wuerde_eher') { header('Location: /modes/wuerde_eher/wuerde_eher.php?code=' . $code); exit; }
if ($currentMode === 'zwei_wahrheiten') { header('Location: /modes/zwei_wahrheiten/zwl.php?code=' . $code); exit; }
if ($currentMode === 'kategorien_bombe') { header('Location: /modes/kategorien_bombe/kb.php?code=' . $code); exit; }
if ($currentMode === 'imposter') { header('Location: /modes/imposter/imp.php?code=' . $code); exit; }
if ($currentMode === 'stadt_land_luege') { header('Location: /modes/stadt_land_luege/slg.php?code=' . $code); exit; }
if ($currentMode === 'schaetz_imposter') { header('Location: /modes/schaetz_imposter/sch.php?code=' . $code); exit; }
if ($currentMode === 'meinungs_imposter') { header('Location: /modes/meinungs_imposter/mei.php?code=' . $code); exit; }
if ($currentMode === 'emoji_erklaerer') { header('Location: /modes/emoji_erklaerer/emo.php?code=' . $code); exit; }
if ($currentMode === 'stille_post') { header('Location: /modes/stille_post/sp.php?code=' . $code); exit; }
if ($currentMode === 'speed_kopie') { header('Location: /modes/speed_kopie/sk.php?code=' . $code); exit; }
if ($currentMode === 'hearts') { header('Location: /modes/herzen/herzen.php?code=' . urlencode($code)); exit; }
if ($currentMode === 'last_man_standing') { header('Location: /modes/last_man_standing/lms.php?code=' . urlencode($code)); exit; }
elseif ($currentMode === 'eingestuhlt') { header('Location: /modes/eingestuhlt/eingestuhlt.php?code=' . urlencode($code)); exit; }
elseif ($currentMode === 'dumm_drauf') { header('Location: /modes/dumm_drauf/dumm_drauf.php?code=' . urlencode($code)); exit; }

ensureTeams($roomId);

db()->prepare('
    INSERT INTO kr_room_players (room_id, discord_id, username, avatar, premium, decoration, team_id, last_seen)
    VALUES (?, ?, ?, ?, ?, ?, NULL, NOW())
    ON DUPLICATE KEY UPDATE username = VALUES(username), avatar = VALUES(avatar), premium = VALUES(premium), decoration = VALUES(decoration), last_seen = NOW()
')->execute([
    $roomId, $user['id'], $user['name'] ?? $user['username'], $user['avatar'],
    $user['premium'] ?? 0, $user['decoration'] ?? null
]);
?>
// Version 1.0
