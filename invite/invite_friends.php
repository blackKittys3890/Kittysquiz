<?php
// Version 1.0
// Freunde direkt in den Raum einladen (ohne E-Mail). Nur der Host eines Raums darf das.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /lobby.php'); exit; }

$me = (string)$user['id'];
$code = strtoupper(trim($_POST['code'] ?? ''));
$picked = $_POST['friends'] ?? [];
if (!is_array($picked)) { $picked = []; }

function back_friends(string $msg): void
{
    header('Location: /lobby.php?msg=' . urlencode($msg));
    exit;
}

// Host prüfen
$st = db()->prepare('SELECT id FROM kr_rooms WHERE code = ? AND host_id = ?');
$st->execute([$code, $me]);
if (!$st->fetchColumn()) back_friends('Nur der Host kann Einladungen verschicken.');

if (!$picked) back_friends('Bitte wähle mindestens einen Freund aus.');
if (count($picked) > 20) back_friends('Maximal 20 Freunde auf einmal.');

// Nur bestätigte Freunde zulassen
$st = db()->prepare("SELECT id FROM kr_friends WHERE status = 'accepted'
                     AND ((user_a = ? AND user_b = ?) OR (user_a = ? AND user_b = ?))");

$sent = 0;
$ins = db()->prepare('INSERT IGNORE INTO kr_room_invites (room_code, from_key, to_key) VALUES (?, ?, ?)');
foreach (array_unique($picked) as $friendKey) {
    $friendKey = (string)$friendKey;
    if ($friendKey === '' || $friendKey === $me) { continue; }
    $st->execute([$me, $friendKey, $friendKey, $me]);
    if (!$st->fetchColumn()) { continue; }
    $ins->execute([$code, $me, $friendKey]);
    $sent++;
}

back_friends($sent ? "Einladung an $sent Freund(e) verschickt." : 'Keine gültigen Freunde ausgewählt.');