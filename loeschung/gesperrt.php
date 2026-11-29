<?php
// Version 1.1
// Hinweis für gesperrte Konten. Ohne E-Mail kann der Nutzer hier selbst Einspruch einlegen.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';

$u = $_SESSION['discord_user'] ?? null;
$msg = '';
$frist = null;
if ($u) {
    $key = (string)$u['id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['einspruch'])) {
        db()->prepare("UPDATE kr_deletion_requests SET status = 'objected', objected_at = NOW()
                       WHERE user_key = ? AND status = 'pending' AND ends_at > NOW()")->execute([$key]);
        $msg = 'Dein Einspruch ist eingegangen. Dein Konto ist wieder freigegeben. Du kannst dich jetzt wieder anmelden.';
    }
    $st = db()->prepare("SELECT ends_at FROM kr_deletion_requests WHERE user_key = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $st->execute([$key]);
    $frist = $st->fetchColumn() ?: null;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Konto gesperrt – KittysRätsel</title>
    <link rel="stylesheet" href="/css/base.css?v=1.6">
</head>
<body>
<div class="page">
    <section class="card">
        <h2>Konto gesperrt</h2>
        <?php if ($msg): ?>
            <p><?= htmlspecialchars($msg) ?></p>
            <p><a href="/index.php">Zur Startseite</a></p>
        <?php else: ?>
            <p>Für dieses Konto läuft ein Löschantrag.</p>
            <?php if ($frist): ?>
                <p class="muted">Die Einspruchsfrist endet am <?= htmlspecialchars(date('d.m.Y', strtotime((string)$frist))) ?>. Legst du bis dahin keinen Einspruch ein, wird das Konto gelöscht.</p>
            <?php endif; ?>
            <?php if ($u && $frist): ?>
                <form method="post">
                    <button type="submit" name="einspruch" value="1" class="btn btn-block">Einspruch einlegen</button>
                </form>
            <?php else: ?>
                <p class="muted">Du hast den Antrag per E-Mail erhalten. Dort findest du den Link für einen Einspruch.</p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
</body>
</html>
<!-- Version 1.1 -->