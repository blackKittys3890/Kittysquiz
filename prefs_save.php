<?php
// Version 1.0
// Speichert die Kontoeinstellungen (Farbenblind-Modus, Vorlesen) aus der Abfrage nach dem Anmelden und dem Einstellungs-Tab.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/prefs_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$user || is_guest()) {
    header('Location: /lobby.php');
    exit;
}

$csrf = (string)($_POST['csrf'] ?? '');
if (!hash_equals(prefs_csrf(), $csrf)) {
    header('Location: /lobby.php');
    exit;
}

prefs_set((string)$user['id'], isset($_POST['farbenblind']), isset($_POST['vorlesen']));

// Rücksprung nur auf zwei bekannte Ziele, sonst die Lobby
$ziel = (string)($_POST['zurueck'] ?? '');
$erlaubt = ['/lobby.php', '/profile/index.php#einstellungen'];
if (!in_array($ziel, $erlaubt, true)) $ziel = '/lobby.php';
header('Location: ' . $ziel);
exit;
