<?php
// Version 1.2
// Anmeldung für Testkonten mit Passwort (Name oder Nutzer-ID plus Passwort). Gedacht für ein privates Fenster,
// damit das eigene Konto im normalen Fenster offen bleibt. Das Passwort setzt der Entwickler im Entwickler-Bereich.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

// Nur mit ausdrücklicher Freigabe in config.php: define('TESTLOGIN_ERLAUBT', true);
// Auf dem Live-Server ohne diese Zeile ist die Seite gesperrt.
if (!defined('TESTLOGIN_ERLAUBT') || TESTLOGIN_ERLAUBT !== true) {
    http_response_code(404);
    exit('Nicht gefunden.');
}

function tl_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

if (empty($_SESSION['tl_csrf'])) $_SESSION['tl_csrf'] = bin2hex(random_bytes(16));

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['tl_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $msg = 'Sitzung abgelaufen. Bitte Seite neu laden.';
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');
        $st = db()->prepare('SELECT user_key, display_name, pw_hash FROM kr_test_users
            WHERE (user_key = ? OR display_name = ?) AND pw_hash IS NOT NULL LIMIT 1');
        $st->execute([$name, $name]);
        $t = $st->fetch();
        if ($t && $pw !== '' && password_verify($pw, (string)$t['pw_hash'])) {
            // Nur in diesem Browser: eigenes Konto wird hier nicht übernommen
            session_regenerate_id(true);
            unset($_SESSION['dev_return']);
            $_SESSION['discord_user'] = [
                'id' => (string)$t['user_key'],
                'name' => (string)$t['display_name'],
                'guest' => false,
                'test' => true,
            ];
            // Mit Raumcode direkt ins Board, damit das Testkonto dem Raum beitritt
            $code = strtoupper(trim((string)($_POST['code'] ?? $_GET['code'] ?? '')));
            header('Location: ' . ($code !== '' ? '/modes/punkte/board.php?code=' . urlencode($code) : '/lobby.php'));
            exit;
        }
        // Bremse gegen Ausprobieren
        sleep(1);
        $msg = 'Name oder Passwort stimmen nicht.';
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Testkonto-Anmeldung</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); display: flex; align-items: center; justify-content: center; }
        .card { width: 100%; max-width: 380px; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; }
        h1 { margin-top: 0; font-size: 22px; }
        .muted { opacity: .7; font-size: 14px; }
        .err { color: #ff8fa6; font-weight: bold; }
        input[type=text], input[type=password] { width: 100%; padding: 10px; border-radius: 10px; border: none; font: inherit; background: #3b2a6b; color: #fff; box-sizing: border-box; margin-top: 6px; }
        label { display: block; margin-top: 12px; }
        button { width: 100%; padding: 11px; border: none; border-radius: 10px; background: #3ddbc4; color: #1d1b3a; font-weight: bold; cursor: pointer; margin-top: 16px; }
    </style>
</head>
<body>
<div class="card">
    <h1>Testkonto-Anmeldung</h1>
    <p class="muted">Nur für Testkonten mit gesetztem Passwort. Öffne diese Seite am besten in einem privaten Fenster.</p>
    <?php if ($msg): ?><p class="err"><?= tl_h($msg) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= tl_h($_SESSION['tl_csrf']) ?>">
        <label>Name oder Nutzer-ID<input type="text" name="name" required autocomplete="off"></label>
        <label>Passwort<input type="password" name="password" required autocomplete="off"></label>
        <label>Raumcode (optional)<input type="text" name="code" value="<?= tl_h(strtoupper((string)($_GET['code'] ?? ''))) ?>" autocomplete="off"></label>
        <button type="submit">Anmelden</button>
    </form>
</div>
</body>
</html>
<!-- Version 1.1 -->
