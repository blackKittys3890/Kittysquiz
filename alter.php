<?php
// Version 1.0
// Altersabfrage: 16 oder älter geht direkt. Unter 16 braucht die Zustimmung eines Elternteils per E-Mail.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/invite/mail_helper.php';

$u = $_SESSION['discord_user'] ?? null;
if (!$u) { header('Location: /index.php'); exit; }
$key = (string)$u['id'];
if (empty($_SESSION['alter_csrf'])) $_SESSION['alter_csrf'] = bin2hex(random_bytes(16));
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$status = altersstatus_von($key);
if ($status === 'ok') { header('Location: /lobby.php'); exit; }

$hinweis = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['alter_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültige Anfrage. Bitte Seite neu laden.');
    }
    $aktion = (string)($_POST['aktion'] ?? '');
    if ($aktion === 'alt16' && $status === null) {
        db()->prepare('INSERT INTO kr_altersstatus (user_key, status) VALUES (?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)')->execute([$key, 'ok']);
        header('Location: /lobby.php');
        exit;
    }
    if ($aktion === 'unter16' && $status === null) {
        db()->prepare('INSERT INTO kr_altersstatus (user_key, status) VALUES (?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)')->execute([$key, 'eltern_offen']);
        $status = 'eltern_offen';
    }
    if ($aktion === 'eltern_mail' && $status === 'eltern_offen') {
        $mail = strtolower(trim((string)($_POST['eltern_email'] ?? '')));
        if (!filter_var($mail, FILTER_VALIDATE_EMAIL) || mb_strlen($mail) > 190) {
            $hinweis = 'Bitte eine gültige E-Mail-Adresse eines Elternteils eingeben.';
        } else {
            $token = bin2hex(random_bytes(32));
            db()->prepare('UPDATE kr_altersstatus SET eltern_email = ?, zustimm_hash = ?, zustimm_ablauf = DATE_ADD(NOW(), INTERVAL 72 HOUR) WHERE user_key = ?')
                ->execute([$mail, hash('sha256', $token), $key]);
            $link = 'https://kittysquiz.app/alter_bestaetigen.php?t=' . $token;
            $text = "Hallo,\n\n" . ($u['name'] ?? 'Ihr Kind') . " möchte KittysQuiz mit einem Konto nutzen. Dafür brauchen wir Ihre Zustimmung.\n\n"
                . "Gespeichert werden nur Anzeigename, Profilbild und Spielstände. Mit dem Link stimmen Sie zu (gültig 72 Stunden):\n" . $link . "\n\n"
                . "Wenn Sie nicht zustimmen, müssen Sie nichts tun. Das Konto bleibt dann gesperrt.\n\nKittysQuiz";
            send_app_mail($mail, 'Zustimmung für ein KittysQuiz-Konto', $text);
            $hinweis = 'Wir haben eine E-Mail an die angegebene Adresse geschickt. Die Zustimmung gilt 72 Stunden.';
        }
    }
    if ($aktion === 'neue_adresse' && $status === 'eltern_offen') {
        db()->prepare('UPDATE kr_altersstatus SET eltern_email = NULL, zustimm_hash = NULL, zustimm_ablauf = NULL WHERE user_key = ?')->execute([$key]);
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Altersabfrage – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff; background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        .card { max-width: 480px; margin: 40px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.6; }
        button, input[type=submit] { padding: 12px 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 16px; background: #ffd23f; color: #2a1b00; cursor: pointer; margin: 6px 4px 0 0; }
        button.ghost { background: #3b2a6b; color: #fff; }
        input[type=email] { width: 100%; box-sizing: border-box; padding: 12px; border-radius: 12px; border: 1px solid #5d4b8a; background: #241b40; color: #fff; font-size: 16px; }
        .hinweis { background: rgba(255,255,255,.1); border-radius: 12px; padding: 12px; margin: 12px 0; }
        a { color: #9ff0ff; }
    </style>
</head>
<body>
<div class="card">
<?php if ($status === null): ?>
    <h1>Wie alt bist du?</h1>
    <p>KittysQuiz braucht diese Angabe, bevor du dein Konto nutzen kannst.</p>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['alter_csrf']) ?>">
        <button type="submit" name="aktion" value="alt16">16 Jahre oder älter</button>
        <button type="submit" name="aktion" value="unter16" class="ghost">Jünger als 16</button>
    </form>
<?php elseif ($status === 'eltern_offen'): ?>
    <h1>Zustimmung der Eltern</h1>
    <p>Bis ein Elternteil zustimmt, kannst du KittysQuiz mit diesem Konto nicht nutzen. Du kannst weiterhin als Gast spielen.</p>
    <?php if ($hinweis): ?><div class="hinweis"><?= $h($hinweis) ?></div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['alter_csrf']) ?>">
        <label>E-Mail eines Elternteils<br><input type="email" name="eltern_email" maxlength="190" required></label>
        <button type="submit" name="aktion" value="eltern_mail">Zustimmung anfragen</button>
    </form>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= $h($_SESSION['alter_csrf']) ?>">
        <button type="submit" name="aktion" value="neue_adresse" class="ghost">Andere Adresse eintragen</button>
    </form>
    <p><a href="/logout.php">Abmelden</a> · <a href="/index.php">Als Gast spielen</a></p>
<?php else: ?>
    <h1>Konto gesperrt</h1>
    <p>Die Zustimmung wurde zurückgenommen oder nicht erteilt. Dieses Konto kann nicht genutzt werden.</p>
    <p><a href="/logout.php">Abmelden</a> · <a href="/index.php">Als Gast spielen</a></p>
<?php endif; ?>
</div>
</body>
</html>
