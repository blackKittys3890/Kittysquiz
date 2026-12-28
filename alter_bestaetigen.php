<?php
// Version 1.0
// Zustimmung eines Elternteils: Bestätigung per Klick (Schutz vor automatischem Aufrufen durch Mailfilter).
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/invite/mail_helper.php';

if (empty($_SESSION['bestaetigen_csrf'])) $_SESSION['bestaetigen_csrf'] = bin2hex(random_bytes(16));
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$art = isset($_GET['w']) ? 'widerruf' : 'zustimmung';
$token = (string)($_GET['w'] ?? $_GET['t'] ?? $_POST['token'] ?? '');
$erledigt = '';
$fehler = '';
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    $fehler = 'Der Link ist ungültig.';
}

if (!$fehler && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['bestaetigen_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültige Anfrage.');
    }
    $hash = hash('sha256', $token);
    if ($art === 'zustimmung') {
        $st = db()->prepare('SELECT user_key, eltern_email FROM kr_altersstatus WHERE zustimm_hash = ? AND zustimm_ablauf > NOW() AND status = ?');
        $st->execute([$hash, 'eltern_offen']);
        $zeile = $st->fetch();
        if (!$zeile) {
            $fehler = 'Der Link ist abgelaufen oder wurde schon benutzt.';
        } else {
            $widerruf = bin2hex(random_bytes(32));
            db()->prepare('UPDATE kr_altersstatus SET status = ?, zugestimmt_am = NOW(), zustimm_hash = NULL, zustimm_ablauf = NULL, widerruf_hash = ? WHERE user_key = ?')
                ->execute(['ok', hash('sha256', $widerruf), $zeile['user_key']]);
            $text = "Danke. Sie haben die Nutzung von KittysQuiz zugestimmt.\n\n"
                . "Widerruf jederzeit über diesen Link (das Konto wird dann gesperrt):\nhttps://kittysquiz.app/alter_bestaetigen.php?w=" . $widerruf . "\n\nKittysQuiz";
            send_app_mail((string)$zeile['eltern_email'], 'Zustimmung bestätigt – KittysQuiz', $text);
            $erledigt = 'Danke! Die Zustimmung ist gespeichert. Sie haben eine Bestätigungsmail mit dem Widerruf-Link bekommen.';
        }
    } else {
        $st = db()->prepare('SELECT user_key FROM kr_altersstatus WHERE widerruf_hash = ?');
        $st->execute([$hash]);
        $zeile = $st->fetch();
        if (!$zeile) {
            $fehler = 'Der Link ist ungültig.';
        } else {
            db()->prepare('UPDATE kr_altersstatus SET status = ?, widerruf_hash = NULL WHERE user_key = ?')->execute(['gesperrt', $zeile['user_key']]);
            $erledigt = 'Die Zustimmung wurde widerrufen. Das Konto ist gesperrt.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <link rel="icon" href="/icon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Zustimmung – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff; background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        .card { max-width: 480px; margin: 40px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.6; }
        button { padding: 12px 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 16px; background: #ffd23f; color: #2a1b00; cursor: pointer; }
        a { color: #9ff0ff; }
    </style>
</head>
<body>
<div class="card">
<?php if ($erledigt): ?>
    <h1>Erledigt</h1>
    <p><?= $h($erledigt) ?></p>
<?php elseif ($fehler): ?>
    <h1>Hinweis</h1>
    <p><?= $h($fehler) ?></p>
<?php elseif ($art === 'zustimmung'): ?>
    <h1>Zustimmung erteilen?</h1>
    <p>Ein Konto bei KittysQuiz mit Anzeigename, Profilbild und Spielständen. Mit einem Klick stimmen Sie zu. Sie können jederzeit widerrufen.</p>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['bestaetigen_csrf']) ?>">
        <input type="hidden" name="token" value="<?= $h($token) ?>">
        <button type="submit">Ich stimme zu</button>
    </form>
<?php else: ?>
    <h1>Zustimmung widerrufen?</h1>
    <p>Das Konto wird dann gesperrt.</p>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['bestaetigen_csrf']) ?>">
        <input type="hidden" name="token" value="<?= $h($token) ?>">
        <button type="submit">Widerruf bestätigen</button>
    </form>
<?php endif; ?>
</div>
</body>
</html>
