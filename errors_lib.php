<?php
// Version 1.0
// Zentrale Fehlerbehandlung. Wird per auto_prepend_file vor jeder PHP-Seite geladen,
// damit nicht jede Datei einzeln angepasst werden muss.
// Auf dem Server: Datei "/.debug" im Projektordner anlegen, dann werden Fehler im Browser angezeigt.
// Ohne diese Datei: Fehler werden nur in logs/php_errors.log geschrieben, Besucher sehen nichts.

error_reporting(E_ALL);
ini_set('display_startup_errors', '1');

$kr_debug = is_file(__DIR__ . '/.debug');

if ($kr_debug) {
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');

$kr_logdir = __DIR__ . '/logs';
if (!is_dir($kr_logdir)) {
    @mkdir($kr_logdir, 0750, true);
    @file_put_contents($kr_logdir . '/.htaccess', "Require all denied\n");
}
ini_set('error_log', $kr_logdir . '/php_errors.log');

// Version 1.0
