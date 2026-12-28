<?php
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/i18n.php';
require_once __DIR__ . '/host_settings_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$code = strtoupper((string)($_GET['code'] ?? ''));
$room = hs_q('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) { http_response_code(404); exit('Raum nicht gefunden.'); }
if (!kr_room_is_host((int)$room['id'], (string)$user['id'], (string)$room['host_id'])) {
    http_response_code(403);
    exit('Nur Hosts können die Steuerseite öffnen.');
}

$modeUrl = hs_mode_urls()[$room['mode']] ?? hs_mode_urls()['points'];
$displayUrl = $modeUrl . '?code=' . urlencode($code) . '&host_display=1';
$controlUrl = $modeUrl . '?code=' . urlencode($code) . '&host_control_frame=1';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(t('hm.steuerung_titel', ['code' => $code])) ?></title>
    <style>
        html, body { height: 100%; margin: 0; background: #160f27; color: #fff; font: 15px system-ui, sans-serif; }
        header { display: flex; align-items: center; gap: 12px; padding: 10px 16px; background: #24183a; }
        header h1 { margin: 0; font-size: 18px; flex: 1; }
        header a { color: #fff; background: #6d28d9; padding: 8px 12px; border-radius: 8px; text-decoration: none; font-weight: 700; }
        iframe { width: 100%; height: calc(100% - 52px); border: 0; }
    </style>
</head>
<body>
    <header>
        <h1><?= htmlspecialchars(t('hm.steuerung_titel', ['code' => $code])) ?></h1>
        <a href="<?= htmlspecialchars($displayUrl, ENT_QUOTES) ?>" target="_blank" rel="noopener"><?= t('hm.spielfeld_oeffnen') ?></a>
    </header>
    <iframe src="<?= htmlspecialchars($controlUrl, ENT_QUOTES) ?>" title="Spielsteuerung"></iframe>
</body>
</html>
