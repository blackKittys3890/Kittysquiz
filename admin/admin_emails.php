<?php
// Version 1.0
// Admin: E-Mail-Adressen von Konten lösen oder auf ein anderes Konto übertragen.
// Hilft, wenn eine E-Mail am falschen Konto hängt und deshalb am Haupt-Konto nicht gesetzt werden kann.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) { http_response_code(403); exit('Kein Zugriff. <a href="/team.php">Team-Funktionen</a>'); }

if (empty($_SESSION['em_csrf'])) { $_SESSION['em_csrf'] = bin2hex(random_bytes(16)); }
$csrf = $_SESSION['em_csrf'];

$q = trim((string)($_GET['q'] ?? ''));
$msg = (string)($_SESSION['em_msg'] ?? '');
unset($_SESSION['em_msg']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = '/admin/admin_emails.php?' . http_build_query(['q' => (string)($_POST['q'] ?? '')]);
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $_SESSION['em_msg'] = 'Sitzung abgelaufen, bitte neu versuchen.';
    } else {
        $aktion = (string)($_POST['aktion'] ?? '');
        $von = (string)($_POST['von_key'] ?? '');
        $email = strtolower(trim((string)($_POST['email'] ?? '')));

        $st = db()->prepare('SELECT email FROM kr_emails WHERE user_key = ?');
        $st->execute([$von]);
        $aktuell = (string)$st->fetchColumn();

        if ($von === '' || $aktuell === '' || $aktuell !== $email) {
            $_SESSION['em_msg'] = 'Die E-Mail ist bei diesem Konto nicht (mehr) hinterlegt.';
        } elseif ($aktion === 'entfernen') {
            db()->prepare('DELETE FROM kr_emails WHERE user_key = ? AND email = ?')->execute([$von, $email]);
            $_SESSION['em_msg'] = 'E-Mail vom Konto entfernt. Sie ist jetzt frei.';
        } elseif ($aktion === 'verschieben') {
            $zu = (string)($_POST['zu_key'] ?? '');
            $chk = db()->prepare('SELECT 1 FROM kr_emails WHERE user_key = ?');
            $chk->execute([$zu]);
            if ($zu === '' || $zu === $von) {
                $_SESSION['em_msg'] = 'Bitte ein anderes Zielkonto wählen.';
            } elseif ($chk->fetchColumn()) {
                $_SESSION['em_msg'] = 'Das Zielkonto hat schon eine E-Mail. Erst dort entfernen.';
            } else {
                $pdo = db();
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM kr_emails WHERE user_key = ? AND email = ?')->execute([$von, $email]);
                $pdo->prepare('INSERT INTO kr_emails (user_key, email) VALUES (?, ?)')->execute([$zu, $email]);
                $pdo->commit();
                $_SESSION['em_msg'] = 'E-Mail auf das Zielkonto übertragen.';
            }
        }
    }
    header('Location: ' . $back);
    exit;
}

// Suche nach E-Mail, Name oder Nutzer-Schlüssel
$rows = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $st = db()->prepare(
        'SELECT e.user_key, e.email, p.display_name
           FROM kr_emails e
           LEFT JOIN kr_profiles p ON p.user_key COLLATE utf8mb4_unicode_ci = e.user_key COLLATE utf8mb4_unicode_ci
          WHERE e.email LIKE ? OR e.user_key LIKE ? OR p.display_name LIKE ?
          ORDER BY e.email LIMIT 100');
    $st->execute([$like, $like, $like]);
    $rows = $st->fetchAll();
}

function em_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>E-Mails verwalten – Admin</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .wrap { max-width: 900px; margin: 24px auto; }
        .card { background: rgba(255,255,255,.08); border-radius: 16px; padding: 16px; margin: 12px 0; }
        input, select { padding: 9px; border-radius: 8px; border: none; font: inherit; }
        button { padding: 9px 14px; border: none; border-radius: 8px; background: #ff4fa3; color: #fff; font-weight: bold; cursor: pointer; }
        button.grey { background: #4a4a6a; }
        .muted { opacity: .7; font-size: 14px; }
        .msg { background: rgba(159,240,255,.15); border-radius: 10px; padding: 10px; margin: 10px 0; }
        form.inline { display: inline; }
    </style>
</head>
<body>
<div class="wrap">
    <p><a href="/team.php">← Team-Funktionen</a></p>
    <h1>E-Mails verwalten</h1>
    <p class="muted">Suche nach E-Mail, Name oder Schlüssel. Du kannst eine E-Mail vom Konto lösen oder auf ein anderes Konto übertragen.</p>

    <?php if ($msg): ?><div class="msg"><?= em_h($msg) ?></div><?php endif; ?>

    <form method="get" class="card">
        <input type="text" name="q" value="<?= em_h($q) ?>" placeholder="E-Mail, Name oder Schlüssel" size="40">
        <button type="submit">Suchen</button>
    </form>

    <?php if ($q !== '' && !$rows): ?>
        <p class="muted">Nichts gefunden.</p>
    <?php endif; ?>

    <?php foreach ($rows as $r): ?>
        <div class="card">
            <div><strong><?= em_h($r['email']) ?></strong></div>
            <div class="muted">Konto: <?= em_h($r['display_name'] ?: '(ohne Name)') ?> · <?= em_h($r['user_key']) ?></div>

            <form method="post" class="inline" onsubmit="return confirm('E-Mail wirklich vom Konto entfernen?');">
                <input type="hidden" name="csrf" value="<?= em_h($csrf) ?>">
                <input type="hidden" name="q" value="<?= em_h($q) ?>">
                <input type="hidden" name="aktion" value="entfernen">
                <input type="hidden" name="von_key" value="<?= em_h($r['user_key']) ?>">
                <input type="hidden" name="email" value="<?= em_h($r['email']) ?>">
                <button type="submit" class="grey">E-Mail entfernen</button>
            </form>

            <form method="post" class="inline" style="margin-top:8px">
                <input type="hidden" name="csrf" value="<?= em_h($csrf) ?>">
                <input type="hidden" name="q" value="<?= em_h($q) ?>">
                <input type="hidden" name="aktion" value="verschieben">
                <input type="hidden" name="von_key" value="<?= em_h($r['user_key']) ?>">
                <input type="hidden" name="email" value="<?= em_h($r['email']) ?>">
                <input type="text" name="zu_key" placeholder="Schlüssel des Zielkontos" size="34" required>
                <button type="submit">Übertragen</button>
            </form>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
<!-- Version 1.0 -->
