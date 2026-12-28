<?php
// Version 1.0
// Admin: Bild jedes Abzeichens ersetzen oder auf das Standardbild zurücksetzen.
// Hochgeladene Bilder liegen in uploads/badges/ und haben Vorrang vor img/badges/.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) { http_response_code(403); exit('Nur für Admins.'); }
if (empty($_SESSION['bb_csrf'])) $_SESSION['bb_csrf'] = bin2hex(random_bytes(16));

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$ordner = dirname(__DIR__) . '/uploads/badges';
$typen = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];

// Alle Hochladungen eines Abzeichens entfernen, damit nur eine Datei gilt
function bb_loeschen(string $ordner, string $key): void
{
    foreach (['png', 'webp', 'jpg'] as $ext) @unlink($ordner . '/' . $key . '.' . $ext);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['bb_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültige Anfrage. Bitte Seite neu laden.');
    }
    $key = (string)($_POST['key'] ?? '');
    $aktion = (string)($_POST['aktion'] ?? '');
    $flash = '';

    if (!isset(KR_BADGE_LABELS[$key]) || !preg_match('/^[a-z0-9_]+$/', $key)) {
        $flash = 'Unbekanntes Abzeichen.';
    } elseif ($aktion === 'zuruecksetzen') {
        bb_loeschen($ordner, $key);
        $flash = 'Standardbild ist wieder aktiv.';
    } else {
        $datei = $_FILES['bild'] ?? null;
        if (!$datei || ($datei['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $flash = 'Bitte eine Datei wählen.';
        } elseif (($datei['size'] ?? 0) > 300 * 1024) {
            $flash = 'Die Datei ist größer als 300 KB.';
        } else {
            $info = @getimagesize((string)$datei['tmp_name']);
            if (!$info || !isset($typen[$info[2]]) || $info[0] > 512 || $info[1] > 512) {
                $flash = 'Nur PNG, JPG oder WebP bis 512 × 512 Pixel. SVG ist aus Sicherheitsgründen nicht erlaubt.';
            } else {
                if (!is_dir($ordner)) mkdir($ordner, 0755, true);
                bb_loeschen($ordner, $key);
                if (move_uploaded_file((string)$datei['tmp_name'], $ordner . '/' . $key . '.' . $typen[$info[2]])) {
                    $flash = 'Bild gespeichert.';
                } else {
                    $flash = 'Speichern hat nicht geklappt.';
                }
            }
        }
    }
    $_SESSION['bb_flash'] = $flash;
    header('Location: /admin/badge_bilder.php');
    exit;
}

$flash = $_SESSION['bb_flash'] ?? '';
unset($_SESSION['bb_flash']);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <link rel="icon" href="/icon.ico">
    <meta charset="UTF-8">
    <title>Abzeichen-Bilder – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
</head>
<body>
<div class="page">
    <p><a href="/team.php">← Team-Funktionen</a></p>
    <h1>Abzeichen-Bilder</h1>
    <?php if ($flash): ?><p><strong><?= $h($flash) ?></strong></p><?php endif; ?>
    <p>Hier ersetzt du das Bild jedes Abzeichens. PNG, JPG oder WebP, höchstens 300 KB und 512 × 512 Pixel.</p>

    <table>
        <tr><th>Abzeichen</th><th>Aktuell</th><th>Neues Bild</th><th></th></tr>
        <?php foreach (KR_BADGE_LABELS as $key => $label):
            $eigen = badge_override_url($key);
            $vorschau = $eigen;
            if ($vorschau === null) {
                $ext = is_file(dirname(__DIR__) . '/img/badges/' . $key . '-badge.svg') ? 'svg' : 'png';
                $vorschau = asset_url('/img/badges/' . $key . '-badge.' . $ext);
            }
        ?>
            <tr>
                <td><?= $h($label) ?> <span class="muted">(<?= $h($key) ?>)</span></td>
                <td>
                    <img src="<?= $h($vorschau) ?>" alt="" style="width:32px;height:32px;object-fit:contain;vertical-align:middle;">
                    <?= $eigen ? '<span class="muted">eigenes Bild</span>' : '<span class="muted">Standard</span>' ?>
                </td>
                <td>
                    <form method="post" enctype="multipart/form-data" class="invite-form">
                        <input type="hidden" name="csrf" value="<?= $h($_SESSION['bb_csrf']) ?>">
                        <input type="hidden" name="key" value="<?= $h($key) ?>">
                        <input type="hidden" name="aktion" value="hochladen">
                        <input type="file" name="bild" accept="image/png,image/jpeg,image/webp" required>
                        <button type="submit" class="btn btn-small">Hochladen</button>
                    </form>
                </td>
                <td>
                    <?php if ($eigen): ?>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= $h($_SESSION['bb_csrf']) ?>">
                        <input type="hidden" name="key" value="<?= $h($key) ?>">
                        <input type="hidden" name="aktion" value="zuruecksetzen">
                        <button type="submit" class="btn btn-small">Zurücksetzen</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
</body>
</html>
