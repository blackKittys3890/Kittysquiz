<?php
// Version 1.0
// Spieler-ID neu erzeugen. Nur per POST mit gültigem Formular-Token, nur für das eigene Konto.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/spieler_id_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user || (function_exists('is_guest') && is_guest())) { header('Location: /index.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /profile/index.php'); exit; }
if (!isset($_SESSION['sid_csrf']) || !hash_equals($_SESSION['sid_csrf'], (string)($_POST['csrf'] ?? ''))) {
    http_response_code(400);
    exit('Sitzung abgelaufen. Bitte Seite neu laden.');
}
spieler_id_neu((string)$user['id']);
header('Location: /profile/index.php#vorschau');
exit;
