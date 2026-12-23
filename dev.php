<?php
// Version 1.5
// Entwickler-Bereich: Testkonten (Fake-User) anlegen, eigene API-Keys an Testkonten hinterlegen,
// zwischen Testkonto und eigenem Konto wechseln, Fehlerberichte lesen. Rollen vergibt nur der Admin.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/api_keys_lib.php';

function dv_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Tabellen des Entwickler-Bereichs anlegen, falls sie auf dem Server fehlen (fehlende Spalten werden nachgetragen)
function dev_tabellen(): void
{
    static $fertig = false;
    if ($fertig) return;
    $fertig = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS kr_test_users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            owner_key VARCHAR(64) NOT NULL,
            user_key VARCHAR(64) NOT NULL UNIQUE,
            display_name VARCHAR(100) NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            use_owner_key TINYINT(1) NOT NULL DEFAULT 0,
            pw_hash VARCHAR(255) NULL,
            KEY idx_owner (owner_key)
        ) DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
    }
    foreach ([
        "ALTER TABLE kr_test_users ADD COLUMN use_owner_key TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE kr_test_users ADD COLUMN pw_hash VARCHAR(255) NULL",
        "ALTER TABLE kr_test_users ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP",
    ] as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) {}
    }
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS kr_api_keys (
            user_key VARCHAR(64) NOT NULL,
            provider VARCHAR(20) NOT NULL,
            key_enc TEXT NOT NULL,
            key_hint VARCHAR(8) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_key, provider)
        ) DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
    }
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS kr_roles (
            user_key VARCHAR(64) NOT NULL,
            role VARCHAR(32) NOT NULL,
            PRIMARY KEY (user_key, role)
        ) DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
    }
}
dev_tabellen();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

// Während ein Testkonto aktiv ist, zählt das eigene Konto (dev_return)
$real = $_SESSION['dev_return'] ?? $user;
$realKey = (string)$real['id'];

function dv_has_role(string $key, string $role): bool
{
    $st = db()->prepare('SELECT 1 FROM kr_roles WHERE user_key = ? AND role = ?');
    $st->execute([$key, $role]);
    return (bool)$st->fetchColumn();
}
function dv_is_admin(string $key): bool
{
    $st = db()->prepare('SELECT 1 FROM kr_admins WHERE user_key = ?');
    $st->execute([$key]);
    return (bool)$st->fetchColumn();
}

$isAdmin = dv_is_admin($realKey);
$isDev = $isAdmin || dv_has_role($realKey, 'developer');
if (!$isDev) { header('Location: /team.php'); exit; }

if (empty($_SESSION['dv_csrf'])) $_SESSION['dv_csrf'] = bin2hex(random_bytes(16));

$flash = $_SESSION['dv_flash'] ?? '';
unset($_SESSION['dv_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $back = 'dev.php';
    try {
        if (!hash_equals($_SESSION['dv_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sitzung abgelaufen. Bitte Seite neu laden.');
        }
        $tid = (int)($_POST['id'] ?? 0);

        if ($action === 'switch_back') {
            if (!empty($_SESSION['dev_return'])) {
                $_SESSION['discord_user'] = $_SESSION['dev_return'];
                unset($_SESSION['dev_return']);
            }
            $_SESSION['dv_flash'] = 'Zurück in deinem Konto.';
        }
        elseif (!empty($_SESSION['dev_return'])) {
            throw new RuntimeException('Im Testkonto sind Änderungen gesperrt. Bitte zuerst zurückwechseln.');
        }
        elseif ($action === 'add_test') {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Name: 1 bis 100 Zeichen.');
            $key = 'test_' . bin2hex(random_bytes(6));
            db()->prepare('INSERT INTO kr_test_users (owner_key, user_key, display_name) VALUES (?, ?, ?)')
                ->execute([$me, $key, $name]);
            $_SESSION['dv_flash'] = 'Testkonto „' . $name . '“ angelegt.';
        }
        elseif ($action === 'del_test') {
            $st = db()->prepare('SELECT user_key FROM kr_test_users WHERE id = ? AND owner_key = ?');
            $st->execute([$tid, $me]);
            $key = $st->fetchColumn();
            if (!$key) throw new RuntimeException('Testkonto nicht gefunden.');
            db()->prepare('DELETE FROM kr_api_keys WHERE user_key = ?')->execute([$key]);
            db()->prepare('DELETE FROM kr_test_users WHERE id = ?')->execute([$tid]);
            $_SESSION['dv_flash'] = 'Testkonto gelöscht.';
        }
        elseif ($action === 'switch_test') {
            $st = db()->prepare('SELECT user_key, display_name FROM kr_test_users WHERE id = ? AND owner_key = ?');
            $st->execute([$tid, $me]);
            $t = $st->fetch();
            if (!$t) throw new RuntimeException('Testkonto nicht gefunden.');
            $_SESSION['dev_return'] = $user;
            $_SESSION['discord_user'] = ['id' => (string)$t['user_key'], 'name' => (string)$t['display_name'], 'guest' => false, 'test' => true];
            header('Location: /team.php');
            exit;
        }
        elseif ($action === 'invite_key') {
            $st = db()->prepare('SELECT user_key FROM kr_test_users WHERE id = ? AND owner_key = ?');
            $st->execute([$tid, $me]);
            $key = $st->fetchColumn();
            if (!$key) throw new RuntimeException('Testkonto nicht gefunden.');
            $plain = trim((string)($_POST['api_key'] ?? ''));
            if ($plain === '') throw new RuntimeException('Bitte einen Schlüssel eintragen, oder die Option „Meinen Schlüssel nutzen“ aktivieren.');
            ak_save((string)$key, (string)($_POST['provider'] ?? ''), $plain);
            $_SESSION['dv_flash'] = 'Schlüssel beim Testkonto hinterlegt.';
        }
        elseif ($action === 'set_password') {
            $pw = (string)($_POST['password'] ?? '');
            if (mb_strlen($pw) < 8) throw new RuntimeException('Das Passwort muss mindestens 8 Zeichen haben.');
            $st = db()->prepare('SELECT 1 FROM kr_test_users WHERE id = ? AND owner_key = ?');
            $st->execute([$tid, $me]);
            if (!$st->fetchColumn()) throw new RuntimeException('Testkonto nicht gefunden.');
            db()->prepare('UPDATE kr_test_users SET pw_hash = ? WHERE id = ? AND owner_key = ?')
                ->execute([password_hash($pw, PASSWORD_DEFAULT), $tid, $me]);
            $_SESSION['dv_flash'] = 'Passwort gesetzt. Anmeldung über testlogin.php möglich.';
        }
        elseif ($action === 'toggle_owner_key') {
            $st = db()->prepare('SELECT use_owner_key FROM kr_test_users WHERE id = ? AND owner_key = ?');
            $st->execute([$tid, $me]);
            $cur = $st->fetchColumn();
            if ($cur === false) throw new RuntimeException('Testkonto nicht gefunden.');
            $new = (int)$cur ? 0 : 1;
            db()->prepare('UPDATE kr_test_users SET use_owner_key = ? WHERE id = ? AND owner_key = ?')->execute([$new, $tid, $me]);
            $_SESSION['dv_flash'] = $new ? 'Testkonto nutzt jetzt deinen Schlüssel, wenn es keinen eigenen hat.' : 'Option ausgeschaltet.';
        }
        elseif ($action === 'uninvite_key') {
            $st = db()->prepare('SELECT user_key FROM kr_test_users WHERE id = ? AND owner_key = ?');
            $st->execute([$tid, $me]);
            $key = $st->fetchColumn();
            if (!$key) throw new RuntimeException('Testkonto nicht gefunden.');
            ak_delete((string)$key, (string)($_POST['provider'] ?? ''));
            $_SESSION['dv_flash'] = 'Schlüssel entfernt.';
        }
        elseif ($action === 'set_role') {
            if (!$isAdmin) throw new RuntimeException('Rollen vergibt nur der Admin.');
            $rk = trim((string)($_POST['user_key'] ?? ''));
            $role = (string)($_POST['role'] ?? '');
            if ($rk === '' || !in_array($role, ['developer', 'supporter', 'moderator'], true)) throw new RuntimeException('Bitte Nutzer-ID und Rolle angeben.');
            if (!empty($_POST['remove'])) {
                db()->prepare('DELETE FROM kr_roles WHERE user_key = ? AND role = ?')->execute([$rk, $role]);
                $_SESSION['dv_flash'] = 'Rolle entfernt.';
            } else {
                db()->prepare('INSERT IGNORE INTO kr_roles (user_key, role) VALUES (?, ?)')->execute([$rk, $role]);
                $_SESSION['dv_flash'] = 'Rolle vergeben.';
            }
        }
        elseif ($action === 'bug_done') {
            // Bug-Hunter-Abzeichen vergibt nur der Admin auf der Abzeichen-Seite
            db()->prepare("UPDATE kr_bug_reports SET status = 'erledigt' WHERE id = ?")->execute([$tid]);
            $_SESSION['dv_flash'] = 'Fehlerbericht als erledigt markiert.';
        }
    } catch (Throwable $e) {
        $_SESSION['dv_flash'] = $e->getMessage();
    }
    header('Location: ' . $back);
    exit;
}

$switched = !empty($_SESSION['dev_return']);
$tests = [];
$bugs = [];
$roles = [];
if (!$switched) {
    $st = db()->prepare('SELECT id, user_key, display_name, created_at, use_owner_key, (pw_hash IS NOT NULL) AS has_pw FROM kr_test_users WHERE owner_key = ? ORDER BY id DESC');
    $st->execute([$realKey]);
    $tests = $st->fetchAll();
    $bugs = db()->query("SELECT b.id, b.reporter_key, b.room_code, b.page, b.text, b.created_at FROM kr_bug_reports b WHERE b.status = 'offen' ORDER BY b.id DESC LIMIT 200")->fetchAll();
    if ($isAdmin) {
        $roles = db()->query('SELECT user_key, role FROM kr_roles ORDER BY role, user_key')->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entwickler – <?= dv_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 860px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.5; }
        h1 { margin-top: 0; }
        h2 { color: #ffd23f; font-size: 19px; margin-top: 26px; }
        .muted { opacity: .7; font-size: 14px; }
        .flash { color: #9ff0ff; font-weight: bold; }
        input[type=text], input[type=password], select { padding: 9px; border-radius: 10px; border: none; font: inherit; background: #3b2a6b; color: #fff; }
        button { padding: 8px 14px; border: none; border-radius: 10px; background: #3ddbc4; color: #1d1b3a; font-weight: bold; cursor: pointer; }
        button.grey { background: rgba(255,255,255,.14); color: #fff; }
        button.danger { background: #ff3b5c; color: #fff; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        td, th { text-align: left; padding: 8px; border-bottom: 1px solid rgba(255,255,255,.12); vertical-align: top; }
        form.inline { display: inline; }
    </style>
</head>
<body>
<div class="card">
    <p><a href="/team.php">← Team-Funktionen</a></p>
    <h1>Entwickler</h1>
    <?php if ($flash): ?><p class="flash"><?= dv_h($flash) ?></p><?php endif; ?>

    <?php if ($switched): ?>
        <p>Du bist gerade im Testkonto <strong><?= dv_h($user['name'] ?? '') ?></strong> angemeldet.</p>
        <form method="post">
            <input type="hidden" name="action" value="switch_back">
            <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
            <button type="submit">Zurück zu meinem Konto</button>
        </form>
    <?php else: ?>

        <h2>Testkonten</h2>
        <p class="muted">Ein Testkonto ist ein Fake-Nutzer zum Ausprobieren der Modi. Du kannst dich damit in einem Browserfenster anmelden, während du im anderen dein eigenes Konto nutzt.</p>
        <form method="post">
            <input type="hidden" name="action" value="add_test">
            <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
            <input type="text" name="name" maxlength="100" placeholder="Name des Testkontos" required>
            <button type="submit">Anlegen</button>
        </form>

        <?php if (!$tests): ?>
            <p class="muted">Noch keine Testkonten.</p>
        <?php else: ?>
            <table>
                <tr><th>Name</th><th>API-Schlüssel</th><th></th></tr>
                <?php foreach ($tests as $t):
                    $ov = ak_overview((string)$t['user_key']);
                ?>
                    <tr>
                        <td><?= dv_h($t['display_name']) ?><div class="muted"><?= dv_h($t['user_key']) ?></div></td>
                        <td>
                            <?php if (!$ov): ?><span class="muted">keine</span><?php endif; ?>
                            <?php foreach ($ov as $prov => $info): ?>
                                <div><?= dv_h($prov) ?> · …<?= dv_h($info['hint']) ?>
                                    <form method="post" class="inline">
                                        <input type="hidden" name="action" value="uninvite_key">
                                        <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                        <input type="hidden" name="provider" value="<?= dv_h($prov) ?>">
                                        <button type="submit" class="grey">entfernen</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                            <form method="post" style="margin-top:6px;">
                                <input type="hidden" name="action" value="invite_key">
                                <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                <select name="provider">
                                    <?php foreach (AK_PROVIDERS as $pid => $p): ?>
                                        <option value="<?= dv_h($pid) ?>"><?= dv_h($p['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="password" name="api_key" placeholder="API-Key (optional)" autocomplete="off">
                                <button type="submit">Schlüssel einladen</button>
                            </form>
                            <form method="post" style="margin-top:6px;">
                                <input type="hidden" name="action" value="toggle_owner_key">
                                <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                <span class="muted"><?= (int)($t['use_owner_key'] ?? 0) ? 'Nutzt deinen Schlüssel, wenn kein eigener da ist: an' : 'Deinen Schlüssel nutzen: aus' ?></span>
                                <button type="submit" class="grey">umschalten</button>
                            </form>
                            <form method="post" style="margin-top:6px;">
                                <input type="hidden" name="action" value="set_password">
                                <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                <input type="password" name="password" placeholder="Neues Passwort (min. 8)" autocomplete="new-password" required>
                                <button type="submit" class="grey"><?= !empty($t['has_pw']) ? 'Passwort ändern' : 'Passwort setzen' ?></button>
                            </form>
                        </td>
                        <td>
                            <form method="post" class="inline">
                                <input type="hidden" name="action" value="switch_test">
                                <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                <button type="submit">Anmelden als</button>
                            </form>
                            <form method="post" class="inline" onsubmit="return confirm('Testkonto löschen?')">
                                <input type="hidden" name="action" value="del_test">
                                <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                <button type="submit" class="danger">Löschen</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h2>Fehlerberichte (offen)</h2>
        <?php if (!$bugs): ?>
            <p class="muted">Keine offenen Berichte.</p>
        <?php else: ?>
            <table>
                <tr><th>Zeit</th><th>Von</th><th>Raum/Seite</th><th>Fehler</th><th></th></tr>
                <?php foreach ($bugs as $b): ?>
                    <tr>
                        <td><?= dv_h($b['created_at']) ?></td>
                        <td><?= dv_h($b['reporter_key']) ?></td>
                        <td><?= dv_h(trim(($b['room_code'] ?? '') . ' ' . ($b['page'] ?? ''))) ?></td>
                        <td><?= nl2br(dv_h($b['text'])) ?></td>
                        <td>
                            <form method="post">
                                <input type="hidden" name="action" value="bug_done">
                                <input type="hidden" name="csrf" value="<?= dv_h($_SESSION['dv_csrf']) ?>">
                                <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                <button type="submit" class="grey">erledigt</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
            <h2>Abzeichen</h2>
            <p><a href="/admin/badges_verwalten.php">Abzeichen von Nutzern verwalten</a></p>
        <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
<!-- Version 1.4 -->
