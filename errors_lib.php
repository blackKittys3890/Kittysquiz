<?php
// Zentrale Fehlerbehandlung. Details bleiben verborgen, bis auth.php Admin/Developer bestätigt.
// Für PHP-Routen ohne auth.php per auto_prepend_file laden.

error_reporting(E_ALL);
ini_set('display_startup_errors', '0');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

function kr_errors_set_display(bool $enabled): void
{
    ini_set('display_errors', $enabled ? '1' : '0');
}

$kr_logdir = __DIR__ . '/logs';
if (!is_dir($kr_logdir)) {
    @mkdir($kr_logdir, 0750, true);
    @file_put_contents($kr_logdir . '/.htaccess', "Require all denied\n");
}
ini_set('error_log', $kr_logdir . '/php_errors.log');
