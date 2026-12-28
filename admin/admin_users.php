<?php
// Version 1.3
// Admin-Seite: Benutzer suchen und die Rolle „Lehrer“ vergeben oder entziehen.
// Lehrer bekommen automatisch das Lehrer-Badge (nicht selbst wählbar).
// Neu: Link zum Löschantrag und unten die Konten, die zur Löschung vorgemerkt sind.
require_once dirname(__DIR__) . '/errors_lib.php';
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) {
    http_response_code(403);
    exit('Kein Zugriff. <a href="/team.php">Team-Funktionen</a>');
}

// Speichern (danach Weiterleitung, damit ein Neuladen nichts doppelt schreibt)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key = (string)($_POST['user_key'] ?? '');
    $on  = isset($_POST['teacher']) ? 1 : 0;
    if ($key !== '') {
        db()->prepare('UPDATE kr_profiles SET is_teacher = ? WHERE user_key = ?')->execute([$on, $key]);
        $_SESSION['admin_users_msg'] = $on ? 'Als Lehrer gesetzt.' : 'Lehrer-Rolle entzogen.';
    }
    header('Location: /admin/admin_users.php?' . http_build_query([
        'q' => (string)($_POST['q'] ?? ''),
        'inaktiv' => (int)($_POST['inaktiv'] ?? 0),
        'page' => (int)($_POST['page'] ?? 1),
    ]));
    exit;
}

$msg = (string)($_SESSION['admin_users_msg'] ?? '');
unset($_SESSION['admin_users_msg']);

// Suche über Profile, lokale Konten und verknüpfte Login-Kennungen.
$q = trim((string)($_GET['q'] ?? ''));
$inactive = (int)($_GET['inaktiv'] ?? 0);
$inactive = in_array($inactive, [30, 90], true) ? $inactive : 0;
$requestedPage = max(1, (int)($_GET['page'] ?? 1));
$pageSize = 50;

$directorySql = "
    SELECT
        p.user_key,
        p.display_name,
        p.handle,
        p.is_teacher,
        p.last_seen_at,
        1 AS has_profile,
        COALESCE((
            SELECT GROUP_CONCAT(DISTINCT l.login_key ORDER BY l.login_key SEPARATOR ', ')
            FROM kr_links l
            WHERE l.profile_key = p.user_key
        ), '') AS linked_logins,
        COALESCE((
            SELECT GROUP_CONCAT(DISTINCT u.username ORDER BY u.username SEPARATOR ', ')
            FROM kr_users u
            WHERE CONCAT('local_', u.id) = p.user_key
               OR EXISTS (
                    SELECT 1 FROM kr_links l
                    WHERE l.profile_key = p.user_key AND l.login_key = CONCAT('local_', u.id)
               )
        ), '') AS local_usernames
    FROM kr_profiles p
    UNION ALL
    SELECT
        orphan.user_key,
        COALESCE(GROUP_CONCAT(DISTINCT u.username ORDER BY u.username SEPARATOR ', '), orphan.user_key) AS display_name,
        COALESCE(GROUP_CONCAT(DISTINCT u.username ORDER BY u.username SEPARATOR ', '), orphan.user_key) AS handle,
        0 AS is_teacher,
        NULL AS last_seen_at,
        0 AS has_profile,
        COALESCE(GROUP_CONCAT(DISTINCT l.login_key ORDER BY l.login_key SEPARATOR ', '), '') AS linked_logins,
        COALESCE(GROUP_CONCAT(DISTINCT u.username ORDER BY u.username SEPARATOR ', '), '') AS local_usernames
    FROM (
        SELECT l.profile_key AS user_key
        FROM kr_links l
        LEFT JOIN kr_profiles p ON p.user_key = l.profile_key
        WHERE p.user_key IS NULL
        UNION
        SELECT COALESCE(l.profile_key, CONCAT('local_', u.id)) AS user_key
        FROM kr_users u
        LEFT JOIN kr_links l ON l.login_key = CONCAT('local_', u.id)
        LEFT JOIN kr_profiles p ON p.user_key = COALESCE(l.profile_key, CONCAT('local_', u.id))
        WHERE p.user_key IS NULL
    ) AS orphan
    LEFT JOIN kr_links l ON l.profile_key = orphan.user_key
    LEFT JOIN kr_users u ON l.login_key = CONCAT('local_', u.id) OR CONCAT('local_', u.id) = orphan.user_key
    GROUP BY orphan.user_key
";

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(user_key LIKE ? OR display_name LIKE ? OR handle LIKE ? OR linked_logins LIKE ? OR local_usernames LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($inactive > 0) {
    $where[] = '(last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL ' . $inactive . ' DAY)';
}
$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$count = db()->prepare('SELECT COUNT(*) FROM (' . $directorySql . ') AS directory' . $filterSql);
$count->execute($params);
$totalUsers = (int)$count->fetchColumn();
$totalPages = max(1, (int)ceil($totalUsers / $pageSize));
$page = min($requestedPage, $totalPages);
$offset = ($page - 1) * $pageSize;

$sql = 'SELECT * FROM (' . $directorySql . ') AS directory' . $filterSql . ' ORDER BY display_name, user_key LIMIT ' . $pageSize . ' OFFSET ?';
$params[] = $offset;
$st = db()->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// Konten mit offenem Löschantrag (unten angezeigt)
$zurLoeschung = [];
try {
    $zurLoeschung = db()->query("SELECT r.user_key, r.ends_at, r.created_at, p.display_name
                                 FROM kr_deletion_requests r
                                 LEFT JOIN kr_profiles p ON p.user_key COLLATE utf8mb4_unicode_ci = r.user_key COLLATE utf8mb4_unicode_ci
                                 WHERE r.status = 'pending'
                                 ORDER BY r.ends_at ASC")->fetchAll();
} catch (Throwable $e) {
    $zurLoeschung = []; // Tabelle fehlt noch
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Benutzer &amp; Lehrer – Admin</title>
    <link rel="stylesheet" href="/css/base.css?v=1.6">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
</head>
<body>
<div class="page">
    <header class="topbar">
        <div class="brand">Benutzer &amp; Lehrer</div>
        <a class="btn btn-ghost btn-small" href="/team.php">Team-Funktionen</a>
    </header>

    <section class="card">
        <h2>Suchen</h2>
        <form method="get" class="join-row">
            <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Name, @Benutzername oder Kennung (z. B. local_11)">
            <select name="inaktiv">
                <option value="0" <?= $inactive === 0 ? 'selected' : '' ?>>alle</option>
                <option value="30" <?= $inactive === 30 ? 'selected' : '' ?>>seit 30 Tagen inaktiv</option>
                <option value="90" <?= $inactive === 90 ? 'selected' : '' ?>>seit 90 Tagen inaktiv</option>
            </select>
            <button type="submit" class="btn btn-small">Suchen</button>
        </form>
        <?php if ($msg): ?><p class="muted" style="margin-top:10px;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    </section>

    <section class="card">
        <h2>Benutzer (<?= number_format($totalUsers, 0, ',', '.') ?>)</h2>
        <?php if (!$rows): ?>
            <p class="muted">Keine Benutzer gefunden.</p>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
            <form method="post" class="room" style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin-bottom:8px;">
                <input type="hidden" name="user_key" value="<?= htmlspecialchars((string)$r['user_key']) ?>">
                <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                <input type="hidden" name="inaktiv" value="<?= $inactive ?>">
                <input type="hidden" name="page" value="<?= $page ?>">
                <div>
                    <strong><?= htmlspecialchars($r['display_name'] ?: 'Spieler') ?></strong>
                    <?php if (!empty($r['handle'])): ?><span class="muted">@<?= htmlspecialchars((string)$r['handle']) ?></span><?php endif; ?>
                    <div class="muted" style="font-size:13px;">Kennung: <code><?= htmlspecialchars((string)$r['user_key']) ?></code>
                        <?php if (!empty($r['linked_logins'])): ?> · verbundene Logins: <code><?= htmlspecialchars((string)$r['linked_logins']) ?></code><?php endif; ?>
                        <?php if (!empty($r['local_usernames'])): ?> · lokaler Benutzername: <?= htmlspecialchars((string)$r['local_usernames']) ?><?php endif; ?>
                    </div>
                    <div class="muted" style="font-size:13px;">zuletzt in der Lobby:
                        <?= empty($r['has_profile']) ? 'nicht erfasst (kein Profil)' : (!empty($r['last_seen_at']) ? htmlspecialchars(date('d.m.Y H:i', strtotime((string)$r['last_seen_at']))) : 'nie') ?>
                    </div>
                </div>
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                    <?php if (!empty($r['has_profile'])): ?>
                        <label><input type="checkbox" name="teacher" value="1" <?= !empty($r['is_teacher']) ? 'checked' : '' ?>> Lehrer</label>
                        <button type="submit" class="btn btn-small">Speichern</button>
                    <?php else: ?>
                        <span class="muted">Noch kein Profil</span>
                    <?php endif; ?>
                    <a class="btn btn-ghost btn-small" href="/admin/admin_loeschantraege.php?q=<?= urlencode((string)($r['display_name'] ?: '')) ?>">Löschantrag</a>
                </div>
            </form>
        <?php endforeach; ?>
        <?php if ($totalPages > 1): ?>
            <nav aria-label="Benutzerseiten" style="display:flex;gap:12px;align-items:center;justify-content:center;margin-top:16px;">
                <?php if ($page > 1): ?>
                    <a class="btn btn-ghost btn-small" href="?<?= http_build_query(['q' => $q, 'inaktiv' => $inactive, 'page' => $page - 1]) ?>">Zurück</a>
                <?php endif; ?>
                <span class="muted">Seite <?= $page ?> von <?= $totalPages ?></span>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-ghost btn-small" href="?<?= http_build_query(['q' => $q, 'inaktiv' => $inactive, 'page' => $page + 1]) ?>">Weiter</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Zur Löschung vorgemerkt</h2>
        <?php if (!$zurLoeschung): ?>
            <p class="muted">Keine Konten mit offenem Löschantrag.</p>
        <?php endif; ?>
        <?php foreach ($zurLoeschung as $z): ?>
            <div class="room" style="margin-bottom:8px;">
                <strong><?= htmlspecialchars($z['display_name'] ?: $z['user_key']) ?></strong>
                <div class="muted" style="font-size:13px;">
                    Antrag: <?= htmlspecialchars(date('d.m.Y', strtotime((string)$z['created_at']))) ?>,
                    Löschung ab: <?= htmlspecialchars(date('d.m.Y', strtotime((string)$z['ends_at']))) ?>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</div>
</body>
</html>
<!-- Version 1.3 -->