<?php
// Version 1.0
// Schaltet den Developer-Modus ein oder aus. Nur für Developer und Admins.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/dev_panel_lib.php';

$back = (string)($_POST['back'] ?? '/lobby.php');
if (!str_starts_with($back, '/')) $back = '/lobby.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && dev_is_dev() && hash_equals(dev_csrf(), (string)($_POST['csrf'] ?? ''))) {
    $_SESSION['dev_mode'] = ($_POST['state'] ?? '') === 'on';
}
header('Location: ' . $back);
exit;
