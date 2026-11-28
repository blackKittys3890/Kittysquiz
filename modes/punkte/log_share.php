<?php
// Version 1.0
// Schreibt Ereignisse vom „Song für alle teilen“ in eine Textdatei (zum Nachschauen).
$msg = substr((string)($_POST['msg'] ?? ''), 0, 500);
$code = substr((string)($_POST['code'] ?? ''), 0, 20);
$ua = substr((string)($_POST['ua'] ?? ''), 0, 300);
if ($msg !== '') {
    @file_put_contents(__DIR__ . '/share_log.txt',
        date('Y-m-d H:i:s') . " | Raum $code | $msg | $ua\n", FILE_APPEND);
}
header('Content-Type: text/plain; charset=utf-8');
echo 'ok';
// Version 1.0