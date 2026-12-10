<?php
// Version 1.0
// Gast-Anmeldung von der Startseite: nur ein Name, kein Konto. Mit Raumcode geht es direkt in den Raum.
// Der Name gilt nur für die laufende Runde; inaktive Gäste werden nach 6 Stunden aus den Räumen entfernt.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/rate_lib.php';
require_once __DIR__ . '/modes/host_settings_lib.php';

$code = strtoupper(trim((string)($_GET['code'] ?? $_POST['code'] ?? '')));
$room = null;
if ($code !== '' && preg_match('/^[A-Z0-9]{4,10}$/', $code)) {
    $st = db()->prepare('SELECT code, mode FROM kr_rooms WHERE code = ?');
    $st->execute([$code]);
    $room = $st->fetch() ?: null;
}
$ziel = $room ? hs_mode_url((string)$room['mode'], (string)$room['code']) : 'lobby.php';

// Angemeldete Konten brauchen keinen Gast-Namen
$aktuell = $_SESSION['discord_user'] ?? null;
if ($aktuell && empty($aktuell['guest'])) {
    header('Location: ' . $ziel);
    exit;
}

$fehler = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!rate_hit('gast:ip:' . rate_ip(), 30, 3600)) {
        $fehler = 'Zu viele Versuche. Bitte warte ein paar Minuten.';
    } else {
        $name = trim(preg_replace('/\s+/', ' ', (string)($_POST['name'] ?? '')));
        $name = mb_substr($name, 0, 20);
        if (mb_strlen($name) < 2) {
            $fehler = 'Bitte gib mindestens 2 Zeichen ein.';
        } else {
            session_regenerate_id(true);
            $_SESSION['discord_user'] = [
                'id'         => 'guest_' . bin2hex(random_bytes(8)),
                'name'       => $name,
                'username'   => $name,
                'avatar'     => null,
                'premium'    => 0,
                'decoration' => null,
                'guest'      => true,
            ];
            $_SESSION['guest_room_page'] = $ziel;
            header('Location: ' . $ziel);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Als Gast spielen – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.6">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
</head>
<body>
<div class="page">
    <section class="card" style="max-width:420px;margin:40px auto;">
        <h2>Als Gast spielen</h2>
        <p class="muted">Du brauchst kein Konto. Dein Name wird nur für die laufende Runde verwendet und nach 6 Stunden ohne Aktivität entfernt. Gäste landen nicht in der Spielhistorie.</p>
        <?php if ($room): ?><p class="muted">Raum <?= htmlspecialchars((string)$room['code']) ?></p><?php endif; ?>
        <?php if ($fehler !== ''): ?><p class="error"><?= htmlspecialchars($fehler) ?></p><?php endif; ?>
        <form method="post" style="margin-top:12px;">
            <input type="hidden" name="code" value="<?= htmlspecialchars($code) ?>">
            <input type="text" name="name" maxlength="20" required placeholder="Dein Name" value="<?= htmlspecialchars((string)($_POST['name'] ?? '')) ?>">
            <button type="submit" class="btn btn-pink" style="margin-top:10px;width:100%;">Weiter</button>
        </form>
        <p style="margin-top:14px;"><a href="index.php">Zurück zur Anmeldung</a></p>
    </section>
</div>
</body>
</html>
