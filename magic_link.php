<?php
// Version 1.0
// Magic Link: Anmelden per Einmal-Link an die hinterlegte E-Mail (15 Minuten gültig).
// Wie beim Passwort-Reset nur für lokale Konten. Die Antwort ist immer gleich.
ini_set('display_errors', '0');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/invite/mail_helper.php';
require_once __DIR__ . '/rate_lib.php';

$gesendet = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    // Höchstens 5 Anfragen pro IP pro Stunde, die Antwort bleibt gleich
    $erlaubt = rate_hit('magic:ip:' . rate_ip(), 5, 3600);
    $gesendet = true;
    if ($erlaubt && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $st = db()->prepare('SELECT user_key FROM kr_emails WHERE email = ?');
        $st->execute([$email]);
        $key = (string)$st->fetchColumn();
        if (str_starts_with($key, 'local_')) {
            db()->prepare('DELETE FROM kr_tokens WHERE user_key = ? AND type = ?')->execute([$key, 'magic']);
            $raw = bin2hex(random_bytes(32));
            db()->prepare("INSERT INTO kr_tokens (type, user_key, token_hash, payload, expires_at) VALUES ('magic', ?, ?, '{}', NOW() + INTERVAL 15 MINUTE)")
                ->execute([$key, hash('sha256', $raw)]);
            $url = 'https://kittysquiz.app/magic_link_einloggen.php?token=' . $raw;
            $text = "Hallo,\n\nüber diesen Link meldest du dich bei KittysQuiz an (15 Minuten gültig, nur einmal nutzbar):\n\n$url\n\n"
                . "Falls du das nicht angefordert hast, ignoriere diese Mail.\n\nKittysQuiz";
            send_app_mail($email, 'Anmelden bei KittysQuiz', $text);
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
    <title>Anmelden per Link – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.6">
</head>
<body>
<div class="card" style="max-width:420px;margin:40px auto;">
    <h2>Anmelden per Link</h2>
    <?php if ($gesendet): ?>
        <p>Wenn zu dieser E-Mail ein Konto gehört, haben wir dir einen Link geschickt. Er ist 15 Minuten gültig und funktioniert nur einmal.</p>
        <p><a href="index.php">Zurück zur Anmeldung</a></p>
    <?php else: ?>
        <p class="muted">Wir schicken dir einen Einmal-Link an deine E-Mail-Adresse. Damit meldest du dich ohne Passwort an.</p>
        <form method="post" style="margin-top:12px;">
            <input type="email" name="email" required maxlength="190" placeholder="E-Mail-Adresse">
            <button type="submit" class="btn btn-pink" style="margin-top:10px;width:100%;">Link senden</button>
        </form>
        <p style="margin-top:14px;"><a href="index.php">Zurück zur Anmeldung</a></p>
    <?php endif; ?>
</div>
</body>
</html>
