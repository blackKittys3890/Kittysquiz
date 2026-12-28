<?php
// Version 1.1
// Alle Team-Funktionen auf einer Seite. Jede Kachel zeigt sich nur, wenn die eigene Rolle sie erlaubt.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/meldungen_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user || is_guest()) { header('Location: /index.php'); exit; }
$key = (string)$user['id'];

$admin = auth_is_admin();
$dev = $admin;
if (!$dev) {
    $rs = db()->prepare("SELECT 1 FROM kr_roles WHERE user_key = ? AND role = 'developer'");
    $rs->execute([$key]);
    $dev = (bool)$rs->fetchColumn();
}
$mod = meldung_darf_pruefen();

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// [Bereich => [Link, Icon, Name, Kurzbeschreibung, darf-Prüfung]]
$bereiche = [
    'Entwickler' => [
        ['/dev.php', '🧪', 'Entwickler-Bereich', 'Testkonten, Fehlerberichte', $dev],
    ],
    'Moderation' => [
        ['/admin/admin_meldungen.php', '🚩', 'Meldungen prüfen', 'Chat- und Sprachmeldungen', $mod],
        ['/admin/admin_loeschantraege.php', '🗑️', 'Löschanträge', 'Anträge und Einsprüche', $admin],
        ['/admin/admin_ideen.php', '🗂️', 'Ideen verwalten', 'Ideen aus der Community', $admin],
        ['/admin/admin_emails.php', '✉️', 'E-Mails verwalten', 'E-Mail vom falschen Konto lösen oder übertragen', $admin],
    ],
    'Admin' => [
        ['/admin/admin_users.php', '🎓', 'Benutzer & Lehrer', 'Konten ansehen, Lehrer-Badge setzen', $admin],
        ['/admin/badges_verwalten.php', '🏅', 'Abzeichen vergeben', 'Developer, Supporter, Bug Hunter, Tester', $admin],
        ['/admin/badge_bilder.php', '🖼️', 'Abzeichen-Bilder', 'Bild jedes Abzeichens ersetzen', $admin],
        ['/admin/badges_eigene.php', '🎖️', 'Eigene Abzeichen', 'Abzeichen selbst anlegen', $admin],
        ['/admin/creators.php', '⭐', 'Creator', 'Creator anlegen, Code vergeben, Status', $admin],
        ['/admin/admin_modes.php', '⚙️', 'Modi verwalten', 'Modi ein- und ausschalten, Tester-Schalter', $admin],
        ['/admin/mode_covers.php', '🖼️', 'Spielmodus-Cover', 'Cover für die Modi hochladen', $admin],
        ['/admin/packs.php', '🎁', 'Packs', 'Lobby-Packs mit Modi und Kategorien', $admin],
        ['/admin/rollen_uebernahme.php', '🔄', 'Discord-Rollen übernehmen', 'Rollen aus Discord einlesen', $admin],
        ['/updates/updates_admin.php', '📣', 'Updates schreiben', 'Blog-Einträge und Discord-Meldung', $admin],
    ],
];

$sichtbar = [];
foreach ($bereiche as $titel => $kacheln) {
    foreach ($kacheln as $k) {
        if ($k[4]) $sichtbar[$titel][] = $k;
    }
}
$de = kr_lang() !== 'en';
?>
<!DOCTYPE html>
<html lang="<?= $de ? 'de' : 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Team-Funktionen – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.7">
    <style>
        body { padding: 22px; }
        .team-wrap { max-width: 980px; margin: 0 auto; }
        h2 { margin: 26px 0 10px; font-size: 18px; color: #ffd23f; }
        .team-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
        .team-kachel { display: block; padding: 18px; border-radius: 18px; background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.12); color: inherit; text-decoration: none; }
        .team-kachel:hover { background: rgba(255,255,255,.14); }
        .team-kachel .ic { font-size: 28px; }
        .team-kachel strong { display: block; margin-top: 6px; font-size: 17px; }
        .team-kachel .sub { opacity: .75; font-size: 13px; margin-top: 4px; }
        .muted { opacity: .7; }
    </style>
</head>
<body>
<div class="team-wrap">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php"><?= $de ? '← Zur Lobby' : '← To the lobby' ?></a></p>
    <h1>Team-Funktionen</h1>
    <p class="muted"><?= $de ? 'Hier siehst du alle Team-Werkzeuge, die dein Konto nutzen darf.' : 'All team tools your account may use are listed here.' ?></p>

    <?php if (!$sichtbar): ?>
        <p class="muted"><?= $de ? 'Für dein Konto gibt es hier gerade keine Team-Funktionen.' : 'There are no team tools for your account right now.' ?></p>
    <?php endif; ?>

    <?php foreach ($sichtbar as $titel => $kacheln): ?>
        <h2><?= $h($titel) ?></h2>
        <div class="team-grid">
            <?php foreach ($kacheln as [$href, $icon, $name, $sub]): ?>
                <a class="team-kachel" href="<?= $h($href) ?>">
                    <span class="ic"><?= $icon ?></span>
                    <strong><?= $h($name) ?></strong>
                    <span class="sub"><?= $h($sub) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
