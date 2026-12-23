<?php
// Version 1.6
// Admin-Übersicht: alle Verwaltungsseiten an einem Ort. Nur für Admins.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

function ai_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) { http_response_code(403); exit('Nur für Admins.'); }
header('Location: /team.php');
exit;

// Offene Zähler für die Kacheln
$offeneLoeschungen = 0;
$offeneFehler = 0;
try {
    $offeneLoeschungen = (int)db()->query("SELECT COUNT(*) FROM kr_deletion_requests WHERE status = 'pending'")->fetchColumn();
} catch (Throwable $e) {
}
try {
    $offeneFehler = (int)db()->query("SELECT COUNT(*) FROM kr_bug_reports WHERE status = 'offen'")->fetchColumn();
} catch (Throwable $e) {
}

$sections = [
    'Entwickler' => [
        ['/dev.php', '🧪', 'Entwickler-Bereich', $offeneFehler ? $offeneFehler . ' Fehlerberichte offen' : 'Testkonten, Fehlerberichte'],
    ],
    'Moderation' => [
        ['/admin/admin_loeschantraege.php', '🗑️', 'Löschanträge', $offeneLoeschungen ? $offeneLoeschungen . ' offen' : 'Anträge und Einsprüche'],
        ['/admin/admin_meldungen.php', '🚩', 'Meldungen', 'Chat- und Sprachmeldungen prüfen'],
        ['/admin/admin_ideen.php', '🗂️', 'Ideen verwalten', 'Ideen aus der Community bearbeiten'],
        ['/admin/admin_emails.php', '✉️', 'E-Mails verwalten', 'E-Mail vom falschen Konto lösen oder übertragen'],
    ],
    'Admin' => [
        ['/admin/admin_users.php', '🎓', 'Benutzer & Lehrer', 'Konten ansehen, Lehrer-Badge setzen'],
        ['/admin/badges_verwalten.php', '🏅', 'Abzeichen', 'Developer, Supporter, Bug Hunter, Erste 100 vergeben'],
        ['/admin/badge_bilder.php', '🖼️', 'Abzeichen-Bilder', 'Bild jedes Abzeichens ersetzen oder zurücksetzen'],
        ['/admin/creators.php', '⭐', 'Creator', 'Creator anlegen, Code vergeben, Status verwalten'],
        ['/admin/admin_modes.php', '⚙️', 'Modi verwalten', 'Modi ein- und ausschalten'],
        ['/admin/packs.php', '🎁', 'Packs', 'Lobby-Packs mit Modi und Kategorien erstellen'],
        ['/updates/updates_admin.php', '📣', 'Updates schreiben', 'Blog-Einträge und Discord-Meldung'],
    ],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Team-Funktionen – <?= ai_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; text-decoration: none; }
        .wrap { max-width: 980px; margin: 24px auto; }
        h1 { margin: 10px 0 4px; }
        .muted { opacity: .7; font-size: 14px; }
        h2 { color: #ffd23f; font-size: 18px; margin: 26px 0 10px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
        .tile { display: block; background: rgba(255,255,255,.08); border-radius: 18px; padding: 18px; color: #fff; border: 1px solid rgba(255,255,255,.12); }
        .tile:hover { background: rgba(255,255,255,.14); }
        .tile .ic { font-size: 28px; }
        .tile strong { display: block; margin-top: 6px; font-size: 17px; }
        .tile .sub { opacity: .75; font-size: 13px; margin-top: 4px; }
        .tile.hot { border-color: #ffd23f; }
    </style>
</head>
<body>
<div class="wrap">
    <p><a href="/team.php">← Team-Funktionen</a></p>
    <h1>Team-Funktionen</h1>
    <p class="muted">Alle Team-Werkzeuge an einem Ort, nach Aufgabe sortiert. Diese Übersicht sehen nur Admins.</p>

    <?php foreach ($sections as $title => $tiles): ?>
        <h2><?= ai_h($title) ?></h2>
        <div class="grid">
            <?php foreach ($tiles as [$href, $icon, $label, $sub]):
                $hot = str_contains($sub, 'offen');
            ?>
                <a class="tile<?= $hot ? ' hot' : '' ?>" href="<?= ai_h($href) ?>">
                    <span class="ic"><?= $icon ?></span>
                    <strong><?= ai_h($label) ?></strong>
                    <span class="sub"><?= ai_h($sub) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
<!-- Version 1.2 -->
