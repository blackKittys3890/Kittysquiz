<?php
// Version 1.0
// Admin: eigene Abzeichen anlegen (Code, Name, Symbol), löschen und an Nutzer vergeben.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

function be_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) { http_response_code(403); exit('Nur für Admins.'); }
if (empty($_SESSION['be_csrf'])) $_SESSION['be_csrf'] = bin2hex(random_bytes(16));

$meldung = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['be_csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Sitzung abgelaufen. Bitte Seite neu laden.');
        $aktion = (string)($_POST['action'] ?? '');
        if ($aktion === 'anlegen') {
            $code = strtolower(preg_replace('/[^a-z0-9_]/', '', (string)($_POST['code'] ?? '')));
            $name = trim((string)($_POST['name'] ?? ''));
            $icon = mb_substr(trim((string)($_POST['icon'] ?? '')), 0, 8);
            if ($code === '' || mb_strlen($code) > 40) throw new RuntimeException('Code: nur Kleinbuchstaben, Ziffern und _ (max. 40).');
            if ($name === '' || mb_strlen($name) > 60) throw new RuntimeException('Name: 1 bis 60 Zeichen.');
            db()->prepare('INSERT INTO kr_badge_defs (code, name, icon) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), icon = VALUES(icon)')
                ->execute([$code, $name, $icon ?: '🏷️']);
            $meldung = 'Abzeichen gespeichert.';
        } elseif ($aktion === 'loeschen') {
            $code = (string)($_POST['code'] ?? '');
            db()->prepare('DELETE FROM kr_user_badges WHERE badge_code = ?')->execute([$code]);
            db()->prepare('DELETE FROM kr_badge_defs WHERE code = ?')->execute([$code]);
            $meldung = 'Abzeichen gelöscht.';
        } elseif ($aktion === 'vergeben') {
            $key = trim((string)($_POST['user_key'] ?? ''));
            $code = (string)($_POST['code'] ?? '');
            if ($key === '' || mb_strlen($key) > 190) throw new RuntimeException('Ungültige Nutzer-ID.');
            $ok = db()->prepare('SELECT 1 FROM kr_badge_defs WHERE code = ?');
            $ok->execute([$code]);
            if (!$ok->fetchColumn()) throw new RuntimeException('Unbekanntes Abzeichen.');
            db()->prepare('INSERT IGNORE INTO kr_user_badges (user_key, badge_code) VALUES (?, ?)')->execute([$key, $code]);
            $meldung = 'Abzeichen vergeben.';
        } elseif ($aktion === 'entziehen') {
            $key = trim((string)($_POST['user_key'] ?? ''));
            db()->prepare('DELETE FROM kr_user_badges WHERE user_key = ? AND badge_code = ?')->execute([$key, (string)($_POST['code'] ?? '')]);
            $meldung = 'Abzeichen entzogen.';
        }
    } catch (Throwable $e) {
        $meldung = $e->getMessage();
    }
}

$abz = db()->query('SELECT code, name, icon FROM kr_badge_defs ORDER BY name')->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Eigene Abzeichen – Admin</title>
    <style>
        body { font-family: system-ui, sans-serif; background:#1f1438; color:#f5f0ff; padding:20px; }
        .box { background: rgba(255,255,255,.07); border-radius:12px; padding:16px; margin:14px 0; max-width:760px; }
        input, select { padding:6px; border-radius:6px; border:1px solid #555; background:#2a1e4a; color:#fff; }
        button { padding:7px 12px; border:none; border-radius:8px; background:#3ddbc4; color:#1f1438; font-weight:bold; cursor:pointer; }
        table { width:100%; border-collapse:collapse; }
        td, th { padding:6px; border-bottom:1px solid rgba(255,255,255,.1); text-align:left; }
        .msg { color:#ffe08a; font-weight:bold; }
    </style>
</head>
<body>
    <p><a href="/team.php" style="color:#9ff0ff">← Team-Funktionen</a></p>
    <h1>Eigene Abzeichen</h1>
    <?php if ($meldung !== ''): ?><p class="msg"><?= be_h($meldung) ?></p><?php endif; ?>
    <div class="box">
        <h2>Neues Abzeichen</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= be_h($_SESSION['be_csrf']) ?>">
            <input type="hidden" name="action" value="anlegen">
            <input name="code" placeholder="Code, z.B. gruenderin" maxlength="40" required>
            <input name="name" placeholder="Name, z.B. Gründerin" maxlength="60" required>
            <input name="icon" placeholder="Symbol, z.B. 🌟" maxlength="8">
            <button type="submit">Speichern</button>
        </form>
    </div>
    <div class="box">
        <h2>Vorhandene Abzeichen</h2>
        <?php if (!$abz): ?><p>Noch keine eigenen Abzeichen.</p><?php endif; ?>
        <table>
            <?php foreach ($abz as $a): ?>
                <tr>
                    <td><?= be_h($a['icon']) ?> <?= be_h($a['name']) ?> <small>(<?= be_h($a['code']) ?>)</small></td>
                    <td>
                        <form method="post" style="display:inline">
                            <input type="hidden" name="csrf" value="<?= be_h($_SESSION['be_csrf']) ?>">
                            <input type="hidden" name="action" value="loeschen">
                            <input type="hidden" name="code" value="<?= be_h($a['code']) ?>">
                            <button type="submit">Löschen</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <div class="box">
        <h2>An Nutzer vergeben oder entziehen</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= be_h($_SESSION['be_csrf']) ?>">
            <input name="user_key" placeholder="Nutzer-ID" maxlength="190" required>
            <select name="code" required>
                <?php foreach ($abz as $a): ?><option value="<?= be_h($a['code']) ?>"><?= be_h($a['icon'] . ' ' . $a['name']) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" name="action" value="vergeben">Vergeben</button>
            <button type="submit" name="action" value="entziehen">Entziehen</button>
        </form>
    </div>
</body>
</html>
<!-- Version 1.0 -->
