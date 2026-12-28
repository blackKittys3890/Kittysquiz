<?php
// Version 1.2
// Admin-Seite: Benutzer suchen und die Rolle „Lehrer“ vergeben oder entziehen.
// Lehrer bekommen automatisch das Lehrer-Badge (nicht selbst wählbar).
// Neu: Link zum Löschantrag und unten die Konten, die zur Löschung vorgemerkt sind.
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
    header('Location: /admin/admin_users.php?' . http_build_query(['q' => (string)($_POST['q'] ?? '')]));
    exit;
}

$msg = (string)($_SESSION['admin_users_msg'] ?? '');
unset($_SESSION['admin_users_msg']);

// Suche nach Anzeigename oder @-Name
$q = trim((string)($_GET['q'] ?? ''));
// Filter: nur Benutzer, die seit X Tagen nicht in der Lobby waren (oder nie)
$inactive = (int)($_GET['inaktiv'] ?? 0);

$sql = 'SELECT user_key, display_name, handle, is_teacher, last_seen_at FROM kr_profiles';
$params = [];
$where = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(display_name LIKE ? OR handle LIKE ?)';
    $params[] = $like;
    $params[] = $like;
}
if ($inactive > 0) {
    $where[] = '(last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL ' . $inactive . ' DAY)';
}
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY display_name LIMIT 100';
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
            <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Name oder @benutzername">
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
        <h2>Benutzer</h2>
        <?php if (!$rows): ?>
            <p class="muted">Keine Benutzer gefunden.</p>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
            <form method="post" class="room" style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin-bottom:8px;">
                <input type="hidden" name="user_key" value="<?= htmlspecialchars((string)$r['user_key']) ?>">
                <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                <div>
                    <strong><?= htmlspecialchars($r['display_name'] ?: 'Spieler') ?></strong>
                    <?php if (!empty($r['handle'])): ?><span class="muted">@<?= htmlspecialchars((string)$r['handle']) ?></span><?php endif; ?>
                    <div class="muted" style="font-size:13px;">zuletzt in der Lobby: <?= !empty($r['last_seen_at']) ? htmlspecialchars(date('d.m.Y H:i', strtotime((string)$r['last_seen_at']))) : 'nie' ?></div>
                </div>
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                    <label><input type="checkbox" name="teacher" value="1" <?= !empty($r['is_teacher']) ? 'checked' : '' ?>> Lehrer</label>
                    <button type="submit" class="btn btn-small">Speichern</button>
                    <a class="btn btn-ghost btn-small" href="/admin/admin_loeschantraege.php?q=<?= urlencode((string)($r['display_name'] ?: '')) ?>">Löschantrag</a>
                </div>
            </form>
        <?php endforeach; ?>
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
<!-- Version 1.2 -->