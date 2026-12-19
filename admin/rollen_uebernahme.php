<?php
// Version 1.0
// Admin-Seite: Bestehende Badges und Verknüpfungen als Discord-Rollenaufträge übernehmen.
// Ersetzt den Start auf der Kommandozeile. Ein Klick legt die Aufträge an, der Discord-Bot führt sie aus.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/discord_rollen_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) {
    http_response_code(403);
    exit('Kein Zugriff. <a href="/lobby.php">Zur Lobby</a>');
}

if (empty($_SESSION['rollen_uebernahme_csrf'])) {
    $_SESSION['rollen_uebernahme_csrf'] = bin2hex(random_bytes(16));
}

$ergebnis = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['rollen_uebernahme_csrf'], $csrf)) {
        http_response_code(400);
        exit('Ungültige Anfrage. Bitte die Seite neu laden.');
    }
    // Alle Profile mit numerischer Discord-Kennung (direkt oder über eine Verknüpfung)
    $profile = db()->query(
        "SELECT user_key FROM kr_profiles WHERE user_key REGEXP '^[0-9]+$'
         UNION
         SELECT profile_key FROM kr_links WHERE login_key REGEXP '^[0-9]+$'"
    )->fetchAll(PDO::FETCH_COLUMN);
    $profile = array_unique(array_map('strval', $profile));
    foreach ($profile as $profilKey) {
        discord_rollen_sync($profilKey);
    }
    $ergebnis = count($profile);
    // Neues Token, damit ein Neuladen des Formulars nichts doppelt auslöst
    $_SESSION['rollen_uebernahme_csrf'] = bin2hex(random_bytes(16));
}

$csrf = $_SESSION['rollen_uebernahme_csrf'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Discord-Rollen übernehmen</title>
    <meta name="robots" content="noindex">
</head>
<body style="font-family:sans-serif;max-width:640px;margin:40px auto;padding:0 16px;">
    <h1>Discord-Rollen übernehmen</h1>
    <p>Legt für alle Konten mit Discord-Verknüpfung Rollenaufträge an. Bestehende Badges (Lehrer, VIP, Premium, Google, Vector) und die Rollen Verifiziert und Discord werden so in die Warteschlange gestellt. Der Discord-Bot führt sie danach aus.</p>
    <p>Die Aktion ist gefahrlos wiederholbar. Doppelte Aufträge entstehen nicht.</p>
    <?php if ($ergebnis !== null): ?>
        <p style="background:#e7f7e7;padding:10px;border-radius:6px;">Fertig: <?= (int)$ergebnis ?> Profile geprüft. Der Bot holt die Aufträge in seinem nächsten Durchlauf ab.</p>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
        <button type="submit" style="padding:10px 16px;">Übernahme starten</button>
    </form>
    <p style="margin-top:24px;"><a href="/admin/admin_users.php">Zurück zur Benutzerverwaltung</a></p>
</body>
</html>
