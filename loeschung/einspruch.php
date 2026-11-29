<?php
// Version 1.0
// Einspruch gegen den Löschantrag über den Link aus der E-Mail.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';

$token = (string)($_GET['t'] ?? '');
$msg = 'Dieser Link ist ungültig oder abgelaufen.';
if ($token !== '') {
    $st = db()->prepare("SELECT id, ends_at FROM kr_deletion_requests WHERE token_hash = ? AND status = 'pending' LIMIT 1");
    $st->execute([hash('sha256', $token)]);
    $r = $st->fetch();
    if ($r && strtotime((string)$r['ends_at']) > time()) {
        db()->prepare("UPDATE kr_deletion_requests SET status = 'objected', objected_at = NOW() WHERE id = ?")->execute([$r['id']]);
        $msg = 'Dein Einspruch ist eingegangen. Dein Konto ist wieder freigegeben. Du kannst dich jetzt wieder anmelden.';
    } elseif ($r) {
        $msg = 'Die Einspruchsfrist ist bereits abgelaufen.';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Einspruch – KittysRätsel</title>
    <link rel="stylesheet" href="/css/base.css?v=1.6">
</head>
<body>
<div class="page">
    <section class="card">
        <h2>Einspruch</h2>
        <p><?= htmlspecialchars($msg) ?></p>
        <p><a href="/index.php">Zur Startseite</a></p>
    </section>
</div>
</body>
</html>
<!-- Version 1.0 -->
