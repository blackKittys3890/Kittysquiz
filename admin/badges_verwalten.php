<?php
// Version 1.3
// Admin: Abzeichen von Nutzern verwalten. Manuell vergeben werden developer, supporter, bug_hunter und gruender.
// Admin und VIP werden automatisch vergeben und hier nur angezeigt.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

function bv_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) { http_response_code(403); exit('Nur für Admins.'); }

if (empty($_SESSION['bv_csrf'])) $_SESSION['bv_csrf'] = bin2hex(random_bytes(16));

$flash = $_SESSION['bv_flash'] ?? '';
unset($_SESSION['bv_flash']);

// Gespeicherte manuelle Abzeichen je Nutzer
function bv_save(string $key, array $wanted): void
{
    $wanted = array_values(array_intersect($wanted, KR_BADGE_MANUAL));
    db()->prepare('DELETE FROM kr_roles WHERE user_key = ? AND role IN (' . implode(',', array_fill(0, count(KR_BADGE_MANUAL), '?')) . ')')
        ->execute(array_merge([$key], KR_BADGE_MANUAL));
    $ins = db()->prepare('INSERT INTO kr_roles (user_key, role) VALUES (?, ?)');
    foreach ($wanted as $role) $ins->execute([$key, $role]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['bv_csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sitzung abgelaufen. Bitte Seite neu laden.');
        $action = (string)($_POST['action'] ?? '');
        $key = trim((string)($_POST['user_key'] ?? ''));
        if ($key === '' || mb_strlen($key) > 64) throw new RuntimeException('Ungültige Nutzer-ID.');
        if ($action === 'save') {
            bv_save($key, (array)($_POST['badges'] ?? []));
            $_SESSION['bv_flash'] = 'Abzeichen gespeichert.';
        }
    } catch (Throwable $e) {
        $_SESSION['bv_flash'] = $e->getMessage();
    }
    $q = trim((string)($_POST['q'] ?? ''));
    header('Location: badges_verwalten.php' . ($q !== '' ? '?q=' . urlencode($q) : ''));
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
$rows = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $st = db()->prepare('SELECT user_key, display_name, handle FROM kr_profiles
        WHERE display_name LIKE ? OR handle LIKE ? OR user_key = ? ORDER BY display_name LIMIT 50');
    $st->execute([$like, $like, $q]);
    $rows = $st->fetchAll();
}
// Gespielte Runden je Nutzer (Entscheidungshilfe, z. B. für den Stammspieler)
$rounds = [];
foreach ($rows as $r) {
    $hs = db()->prepare('SELECT COUNT(*) FROM kr_history WHERE results LIKE ?');
    $hs->execute(['%"id":"' . addcslashes((string)$r['user_key'], '%_\\') . '"%']);
    $rounds[(string)$r['user_key']] = (int)$hs->fetchColumn();
}
// Manuelle Abzeichen für die gefundenen Nutzer
$manual = [];
if ($rows) {
    $keys = array_column($rows, 'user_key');
    $ph = implode(',', array_fill(0, count($keys), '?'));
    $st = db()->prepare("SELECT user_key, role FROM kr_roles WHERE user_key IN ($ph)");
    $st->execute($keys);
    foreach ($st->fetchAll() as $r) $manual[$r['user_key']][] = $r['role'];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Abzeichen verwalten – Admin</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #1f1438; color: #f5f0ff; margin: 0; padding: 30px; }
        a { color: #7fe7d9; }
        .panel { background: rgba(255,255,255,.06); border-radius: 14px; padding: 20px; margin-bottom: 24px; max-width: 980px; }
        input[type=text] { padding: 10px; border-radius: 8px; border: none; background: #3b2a6b; color: #fff; width: 320px; }
        button { padding: 8px 14px; border: none; border-radius: 8px; background: #3ddbc4; color: #1f1438; font-weight: bold; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        td, th { text-align: left; padding: 8px; border-bottom: 1px solid rgba(255,255,255,.1); vertical-align: top; }
        .muted { opacity: .65; font-size: 13px; }
        .msg { color: #7fe7d9; font-weight: bold; }
        label.chk { display: inline-block; margin-right: 12px; }
    </style>
</head>
<body>
    <p><a href="/team.php">← Team-Funktionen</a> · <a href="/admin/admin_users.php">Admin-Nutzer</a></p>
    <h1>Abzeichen verwalten</h1>
    <?php if ($flash): ?><p class="msg"><?= bv_h($flash) ?></p><?php endif; ?>

    <div class="panel">
        <form method="get">
            <input type="text" name="q" value="<?= bv_h($q) ?>" placeholder="Name, @Handle oder Nutzer-ID">
            <button type="submit">Suchen</button>
        </form>
        <p class="muted">Automatisch vergeben werden Admin (Admin-Liste), Stammspieler (ab 20 Runden) und Rätsel-Meister (Platz 1 einer abgeschlossenen Woche). Die anderen setzt nur der Admin hier.</p>

        <?php if ($q === ''): ?>
            <p class="muted">Suche nach einem Nutzer, um Abzeichen zu setzen.</p>
        <?php elseif (!$rows): ?>
            <p>Keine Treffer.</p>
        <?php else: ?>
            <table>
                <tr><th>Nutzer</th><th>Automatisch</th><th>Manuell vergeben</th></tr>
                <?php foreach ($rows as $r):
                    $key = (string)$r['user_key'];
                    $mine = $manual[$key] ?? [];
                    $auto = badge_auto_list($key);
                ?>
                    <tr>
                        <td>
                            <?= bv_h($r['display_name'] ?: 'Spieler') ?>
                            <div class="muted">@<?= bv_h($r['handle']) ?> · <?= bv_h($key) ?> · <?= (int)($rounds[$key] ?? 0) ?> Runden</div>
                        </td>
                        <td><?= $auto ? bv_h(implode(', ', array_map(fn($b) => KR_BADGE_LABELS[$b], $auto))) : '<span class="muted">–</span>' ?></td>
                        <td>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?= bv_h($_SESSION['bv_csrf']) ?>">
                                <input type="hidden" name="action" value="save">
                                <input type="hidden" name="user_key" value="<?= bv_h($key) ?>">
                                <input type="hidden" name="q" value="<?= bv_h($q) ?>">
                                <?php foreach (KR_BADGE_MANUAL as $b): ?>
                                    <label class="chk"><input type="checkbox" name="badges[]" value="<?= bv_h($b) ?>" <?= in_array($b, $mine, true) ? 'checked' : '' ?>> <?= bv_h(KR_BADGE_LABELS[$b]) ?></label>
                                <?php endforeach; ?>
                                <div><button type="submit">Speichern</button></div>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>
<!-- Version 1.3 -->
