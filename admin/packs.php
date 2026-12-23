<?php
// Version 1.0
// Admin: Packs anlegen und bearbeiten. Packs erscheinen auf der Lobby als Karten mit Vorschau.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/packs_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) {
    http_response_code(403);
    exit('Kein Zugriff. <a href="/team.php">Team-Funktionen</a>');
}
pack_schema();

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$modi = hs_mode_labels();
$meldung = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = (string)($_POST['aktion'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($aktion === 'speichern') {
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80, 'UTF-8');
        $beschreibung = mb_substr(trim((string)($_POST['beschreibung'] ?? '')), 0, 300, 'UTF-8');
        $sort = (int)($_POST['sort'] ?? 0);
        $aktiv = isset($_POST['aktiv']) ? 1 : 0;
        $gewaehlt = array_values(array_filter((array)($_POST['modes'] ?? []), fn($m) => isset($modi[$m])));
        $kategorien = array_map(fn($k) => mb_substr(trim((string)$k), 0, 80, 'UTF-8'), preg_split('/\R/', (string)($_POST['kategorien'] ?? '')));
        $kategorien = array_slice(array_values(array_unique(array_filter($kategorien, fn($k) => $k !== ''))), 0, 30);

        if ($name === '') {
            $meldung = 'Name ist Pflicht.';
        } else {
            if ($id > 0) {
                db()->prepare('UPDATE kr_packs SET name = ?, beschreibung = ?, aktiv = ?, sort = ? WHERE id = ?')
                    ->execute([$name, $beschreibung, $aktiv, $sort, $id]);
            } else {
                db()->prepare('INSERT INTO kr_packs (name, beschreibung, aktiv, sort) VALUES (?, ?, ?, ?)')
                    ->execute([$name, $beschreibung, $aktiv, $sort]);
                $id = (int)db()->lastInsertId();
            }
            db()->prepare('DELETE FROM kr_pack_modes WHERE pack_id = ?')->execute([$id]);
            foreach ($gewaehlt as $m) {
                db()->prepare('INSERT INTO kr_pack_modes (pack_id, mode) VALUES (?, ?)')->execute([$id, $m]);
            }
            db()->prepare('DELETE FROM kr_pack_kategorien WHERE pack_id = ?')->execute([$id]);
            foreach ($kategorien as $k) {
                db()->prepare('INSERT INTO kr_pack_kategorien (pack_id, name) VALUES (?, ?)')->execute([$id, $k]);
            }
            header('Location: /admin/packs.php?gespeichert=1');
            exit;
        }
    } elseif ($aktion === 'loeschen' && $id > 0) {
        db()->prepare('DELETE FROM kr_pack_modes WHERE pack_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM kr_pack_kategorien WHERE pack_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM kr_packs WHERE id = ?')->execute([$id]);
        header('Location: /admin/packs.php');
        exit;
    } elseif ($aktion === 'status' && $id > 0) {
        db()->prepare('UPDATE kr_packs SET aktiv = 1 - aktiv WHERE id = ?')->execute([$id]);
        header('Location: /admin/packs.php');
        exit;
    }
}

// Pack zum Bearbeiten laden
$bearbeiten = null;
$gewaehltModi = [];
$katText = '';
if (isset($_GET['id'])) {
    $st = db()->prepare('SELECT id, name, beschreibung, aktiv, sort FROM kr_packs WHERE id = ?');
    $st->execute([(int)$_GET['id']]);
    $bearbeiten = $st->fetch() ?: null;
}
if ($bearbeiten) {
    $st = db()->prepare('SELECT mode FROM kr_pack_modes WHERE pack_id = ?');
    $st->execute([(int)$bearbeiten['id']]);
    $gewaehltModi = $st->fetchAll(PDO::FETCH_COLUMN);
    $st = db()->prepare('SELECT name FROM kr_pack_kategorien WHERE pack_id = ? ORDER BY id');
    $st->execute([(int)$bearbeiten['id']]);
    $katText = implode("\n", $st->fetchAll(PDO::FETCH_COLUMN));
}

$liste = db()->query('SELECT id, name, aktiv, sort FROM kr_packs ORDER BY sort, id')->fetchAll();
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <link rel="icon" href="/icon.ico">
    <meta charset="UTF-8">
    <title>Packs verwalten – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
</head>
<body>
<div class="page">
    <h1>Packs verwalten</h1>
    <?php if (isset($_GET['gespeichert'])): ?><p><strong>Gespeichert.</strong></p><?php endif; ?>
    <?php if ($meldung): ?><p><strong><?= $h($meldung) ?></strong></p><?php endif; ?>

    <h2><?= $bearbeiten ? 'Pack bearbeiten' : 'Neues Pack' ?></h2>
    <form method="post" class="invite-form">
        <input type="hidden" name="aktion" value="speichern">
        <input type="hidden" name="id" value="<?= (int)($bearbeiten['id'] ?? 0) ?>">
        <input type="text" name="name" maxlength="80" placeholder="Name, z. B. Klassenfahrt" value="<?= $h($bearbeiten['name'] ?? '') ?>" required>
        <input type="text" name="beschreibung" maxlength="300" placeholder="Kurze Beschreibung" value="<?= $h($bearbeiten['beschreibung'] ?? '') ?>">
        <input type="number" name="sort" placeholder="Reihenfolge" value="<?= (int)($bearbeiten['sort'] ?? 0) ?>">
        <label><input type="checkbox" name="aktiv" value="1" <?= !$bearbeiten || (int)$bearbeiten['aktiv'] === 1 ? 'checked' : '' ?>> Auf der Lobby zeigen</label>

        <div><strong>Spielmodi im Pack</strong></div>
        <?php foreach ($modi as $key => $label): ?>
            <label><input type="checkbox" name="modes[]" value="<?= $h($key) ?>" <?= in_array($key, $gewaehltModi, true) ? 'checked' : '' ?>> <?= $h($label) ?></label>
        <?php endforeach; ?>

        <div><strong>Vorgeschlagene Kategorien</strong> (eine pro Zeile)</div>
        <textarea name="kategorien" rows="6" placeholder="Lieblingsfilme&#10;Schulzeit&#10;Gruselgeschichten"><?= $h($katText) ?></textarea>

        <button type="submit" class="btn">Speichern</button>
        <?php if ($bearbeiten): ?><a href="/admin/packs.php">Abbrechen</a><?php endif; ?>
    </form>

    <h2>Alle Packs</h2>
    <table>
        <tr><th>ID</th><th>Name</th><th>Sort</th><th>Status</th><th></th></tr>
        <?php foreach ($liste as $p): ?>
            <tr>
                <td><?= (int)$p['id'] ?></td>
                <td><?= $h($p['name']) ?></td>
                <td><?= (int)$p['sort'] ?></td>
                <td><?= (int)$p['aktiv'] === 1 ? 'auf der Lobby' : 'ausgeblendet' ?></td>
                <td>
                    <a href="/admin/packs.php?id=<?= (int)$p['id'] ?>">Bearbeiten</a>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="aktion" value="status">
                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                        <button type="submit" class="btn btn-small"><?= (int)$p['aktiv'] === 1 ? 'Ausblenden' : 'Einblenden' ?></button>
                    </form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Pack wirklich löschen?');">
                        <input type="hidden" name="aktion" value="loeschen">
                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                        <button type="submit" class="btn btn-small">Löschen</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
</body>
</html>
