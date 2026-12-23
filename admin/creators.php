<?php
// Version 1.3
// Admin: Creator anlegen (Code vergeben), Status entziehen oder wieder geben.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/creator/creator_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) {
    http_response_code(403);
    exit('Kein Zugriff. <a href="/team.php">Team-Funktionen</a>');
}

$meldung = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['aktion'] ?? '';
    if ($aktion === 'anlegen') {
        $schluessel = trim((string)($_POST['user_key'] ?? ''));
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60, 'UTF-8');
        if ($name === '' && $schluessel !== '') {
            $st = db()->prepare('SELECT display_name FROM kr_profiles WHERE user_key = ?');
            $st->execute([$schluessel]);
            $name = mb_substr(trim((string)$st->fetchColumn()), 0, 60, 'UTF-8');
        }
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        if ($schluessel === '' || $name === '') {
            $meldung = 'Schlüssel und Name sind Pflicht.';
        } elseif (!preg_match('/^[A-Z0-9_-]{3,20}$/', $code)) {
            $meldung = 'Code: 3 bis 20 Zeichen, nur A–Z, 0–9, _ und -.';
        } else {
            try {
                db()->prepare('INSERT INTO kr_creators (user_key, code, name) VALUES (?, ?, ?)')
                    ->execute([$schluessel, $code, $name]);
                $meldung = 'Creator angelegt.';
            } catch (PDOException $e) {
                $meldung = 'Konnte nicht angelegt werden (Schlüssel oder Code schon vergeben).';
            }
        }
    } elseif ($aktion === 'status') {
        db()->prepare('UPDATE kr_creators SET aktiv = 1 - aktiv WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        $meldung = 'Status geändert. Unterstützer behalten ihr OG-Badge, wenn der Status entzogen wird.';
    } elseif ($aktion === 'hervorheben') {
        db()->prepare('UPDATE kr_creators SET hervorgehoben = 1 - hervorgehoben WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
        $meldung = 'Hervorhebung geändert.';
    }
}

$nutzer = db()->query("SELECT p.user_key, p.display_name, p.handle FROM kr_profiles p
    WHERE p.user_key COLLATE utf8mb4_unicode_ci NOT IN (SELECT user_key COLLATE utf8mb4_unicode_ci FROM kr_creators)
    ORDER BY p.display_name LIMIT 1000")->fetchAll();

$liste = db()->query('SELECT c.*, (SELECT COUNT(*) FROM kr_creator_support s WHERE s.creator_id = c.id) AS anzahl FROM kr_creators c ORDER BY c.id')->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <link rel="icon" href="/icon.ico">
    <meta charset="UTF-8">
    <title>Creator verwalten – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
</head>
<body>
<div class="page">
    <h1>Creator verwalten</h1>
    <?php if ($meldung): ?><p><strong><?= htmlspecialchars($meldung) ?></strong></p><?php endif; ?>

    <h2>Neuen Creator anlegen</h2>
    <form method="post" class="invite-form">
        <input type="hidden" name="aktion" value="anlegen">
        <select name="user_key" required>
            <option value="">– Nutzer wählen –</option>
            <?php foreach ($nutzer as $n): ?>
                <option value="<?= htmlspecialchars((string)$n['user_key']) ?>">
                    <?= htmlspecialchars((string)($n['display_name'] ?: $n['handle'] ?: $n['user_key'])) ?>
                    (<?= htmlspecialchars((string)$n['user_key']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="name" maxlength="60" placeholder="Anzeigename (leer = Profilname)">
        <input type="text" name="code" maxlength="20" placeholder="Creator-Code" required>
        <button type="submit" class="btn">Anlegen</button>
    </form>

    <h2>Alle Creator</h2>
    <table>
        <tr><th>ID</th><th>Name</th><th>Code</th><th>Schlüssel</th><th>Unterstützer</th><th>Status</th><th>Hervorgehoben</th><th></th></tr>
        <?php foreach ($liste as $c): ?>
            <tr>
                <td><?= (int)$c['id'] ?></td>
                <td><?= htmlspecialchars((string)$c['name']) ?></td>
                <td><?= htmlspecialchars((string)$c['code']) ?></td>
                <td><?= htmlspecialchars((string)$c['user_key']) ?></td>
                <td><?= (int)$c['anzahl'] ?></td>
                <td><?= (int)$c['aktiv'] === 1 ? 'aktiv' : 'entzogen (OG)' ?></td>
                <td>
                    <form method="post">
                        <input type="hidden" name="aktion" value="hervorheben">
                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                        <?= (int)$c['hervorgehoben'] === 1 ? 'ja' : 'nein' ?>
                        <button type="submit" class="btn btn-small"><?= (int)$c['hervorgehoben'] === 1 ? 'Entfernen' : 'Hervorheben' ?></button>
                    </form>
                </td>
                <td>
                    <form method="post">
                        <input type="hidden" name="aktion" value="status">
                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                        <button type="submit" class="btn btn-small"><?= (int)$c['aktiv'] === 1 ? 'Status entziehen' : 'Wieder aktivieren' ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
</body>
</html>
