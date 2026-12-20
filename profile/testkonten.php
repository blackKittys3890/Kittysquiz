<?php
// Version 1.0
// Entwickler-Testkonten: anlegen, wechseln und zurück zum eigenen Konto.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/dev_testkonto_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }

// Das eigene Konto (auch wenn gerade ein Testkonto aktiv ist)
$eigen = $_SESSION['test_origin']['id'] ?? $user['id'];
$eigen = (string)$eigen;

if (!testkonto_erlaubt($eigen)) {
    http_response_code(403);
    exit('Kein Zugriff. <a href="/profile/index.php">Zurück zum Profil</a>');
}

if (empty($_SESSION['testkonto_csrf'])) {
    $_SESSION['testkonto_csrf'] = bin2hex(random_bytes(16));
}

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['testkonto_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültige Anfrage. Bitte die Seite neu laden.');
    }
    $aktion = (string)($_POST['aktion'] ?? '');
    if ($aktion === 'anlegen') {
        [, $msg] = testkonto_anlegen($eigen);
    } elseif ($aktion === 'wechseln') {
        [, $msg] = testkonto_wechseln($eigen, (string)($_POST['test_key'] ?? ''));
        if (str_starts_with($msg, 'Du bist jetzt')) {
            header('Location: /profile/index.php');
            exit;
        }
    } elseif ($aktion === 'zurueck') {
        testkonto_zurueck();
        header('Location: /profile/testkonten.php');
        exit;
    }
    $_SESSION['testkonto_msg'] = $msg;
    header('Location: /profile/testkonten.php');
    exit;
}
if (isset($_SESSION['testkonto_msg'])) {
    $msg = (string)$_SESSION['testkonto_msg'];
    unset($_SESSION['testkonto_msg']);
}

$liste = testkonto_liste($eigen);
$imTestkonto = isset($_SESSION['test_origin']);
$csrf = $_SESSION['testkonto_csrf'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entwickler-Testkonten</title>
    <meta name="robots" content="noindex">
</head>
<body style="font-family:sans-serif;max-width:640px;margin:40px auto;padding:0 16px;">
    <h1>Entwickler-Testkonten</h1>
    <p>Du kannst bis zu <?= TESTKONTO_MAX ?> Testkonten anlegen. Sie nutzen deine E-Mail-Adresse mit Zusatz (z. B. name+test1@…), bekommen einen zufälligen Namen und ein Standardbild und tauchen nicht in Ranglisten auf.</p>

    <?php if ($imTestkonto): ?>
        <p style="background:#fff4d6;padding:10px;border-radius:6px;">Du bist gerade im Testkonto <strong><?= htmlspecialchars((string)$user['name']) ?></strong>.
            <form method="post" style="display:inline;">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
                <input type="hidden" name="aktion" value="zurueck">
                <button type="submit">Zurück zu meinem Konto</button>
            </form>
        </p>
    <?php endif; ?>

    <?php if ($msg !== ''): ?>
        <p style="background:#e7f7e7;padding:10px;border-radius:6px;"><?= htmlspecialchars($msg) ?></p>
    <?php endif; ?>

    <h2>Deine Testkonten (<?= count($liste) ?> von <?= TESTKONTO_MAX ?>)</h2>
    <?php if (!$liste): ?>
        <p>Noch keine Testkonten.</p>
    <?php endif; ?>
    <ul>
        <?php foreach ($liste as $t): ?>
            <li style="margin-bottom:8px;">
                <strong><?= htmlspecialchars((string)($t['display_name'] ?? 'Testkonto')) ?></strong>
                <span style="color:#888;">(TEST)</span>
                <form method="post" style="display:inline;margin-left:8px;">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
                    <input type="hidden" name="aktion" value="wechseln">
                    <input type="hidden" name="test_key" value="<?= htmlspecialchars((string)$t['test_key'], ENT_QUOTES) ?>">
                    <button type="submit">Wechseln</button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (count($liste) < TESTKONTO_MAX): ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
        <input type="hidden" name="aktion" value="anlegen">
        <button type="submit" style="padding:10px 16px;">Testkonto anlegen</button>
    </form>
    <?php endif; ?>

    <p style="margin-top:24px;"><a href="/profile/index.php">Zurück zum Profil</a></p>
</body>
</html>
