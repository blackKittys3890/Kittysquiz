<?php
require_once dirname(__DIR__) . '/errors_lib.php';
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/modes/host_settings_lib.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
if (!auth_is_admin()) { http_response_code(403); exit('Nur für Admins.'); }

$modes = hs_mode_labels();
$uploadDir = dirname(__DIR__) . '/uploads/mode_covers';
$extensions = [
    IMAGETYPE_PNG => 'png',
    IMAGETYPE_JPEG => 'jpg',
    IMAGETYPE_WEBP => 'webp',
];

if (empty($_SESSION['mc_csrf'])) $_SESSION['mc_csrf'] = bin2hex(random_bytes(32));

function mc_remove_uploads(string $directory, string $key): bool
{
    $success = true;
    foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
        $path = $directory . '/' . $key . '.' . $extension;
        if (is_file($path) && !unlink($path)) $success = false;
    }
    return $success;
}

function mc_cover_info(string $key, string $uploadDirectory): ?array
{
    foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
        $path = $uploadDirectory . '/' . $key . '.' . $extension;
        if (is_file($path)) {
            return [
                'url' => '/uploads/mode_covers/' . $key . '.' . $extension . '?v=' . (int)filemtime($path),
                'uploaded' => true,
            ];
        }
    }

    foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
        $path = dirname(__DIR__) . '/assets/modes/' . $key . '.' . $extension;
        if (is_file($path)) {
            return [
                'url' => '/assets/modes/' . $key . '.' . $extension . '?v=' . (int)filemtime($path),
                'uploaded' => false,
            ];
        }
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['mc_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Ungültige Anfrage. Bitte Seite neu laden.');
    }

    $key = (string)($_POST['mode'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    $flash = '';

    if (!isset($modes[$key]) || !preg_match('/^[a-z0-9_]+$/', $key)) {
        $flash = 'Unbekannter Spielmodus.';
    } elseif ($action === 'reset') {
        $flash = mc_remove_uploads($uploadDir, $key)
            ? 'Das Standard-Cover ist wieder aktiv.'
            : 'Das hochgeladene Cover konnte nicht vollständig entfernt werden.';
    } elseif ($action === 'upload') {
        $file = $_FILES['cover'] ?? null;
        $uploadError = is_array($file) ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            $flash = 'Die Datei überschreitet die erlaubte Upload-Größe.';
        } elseif (!is_array($file) || $uploadError !== UPLOAD_ERR_OK) {
            $flash = 'Bitte ein Cover auswählen. Erlaubt sind PNG, JPG und WebP.';
        } else {
            $temporaryUpload = (string)($file['tmp_name'] ?? '');
            $size = is_uploaded_file($temporaryUpload) ? filesize($temporaryUpload) : false;
            $image = $size !== false && $size <= 8 * 1024 * 1024 ? @getimagesize($temporaryUpload) : false;
            $extension = $image && isset($extensions[$image[2]]) ? $extensions[$image[2]] : null;

            if (!$image || !$extension || $image[0] > 3840 || $image[1] > 2160) {
                $flash = 'Ungültiges Bild. Erlaubt sind PNG, JPG oder WebP bis 8 MB und maximal 3840 × 2160 Pixel.';
            } elseif (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                $flash = 'Der Upload-Ordner konnte nicht angelegt werden.';
            } else {
                $temporaryPath = $uploadDir . '/.' . $key . '-' . bin2hex(random_bytes(8)) . '.upload';
                if (!move_uploaded_file($temporaryUpload, $temporaryPath)) {
                    $flash = 'Das Cover konnte nicht hochgeladen werden.';
                } elseif (!mc_remove_uploads($uploadDir, $key)) {
                    @unlink($temporaryPath);
                    $flash = 'Das alte Cover konnte nicht ersetzt werden.';
                } elseif (!rename($temporaryPath, $uploadDir . '/' . $key . '.' . $extension)) {
                    @unlink($temporaryPath);
                    $flash = 'Das neue Cover konnte nicht gespeichert werden.';
                } else {
                    $flash = 'Cover gespeichert.';
                }
            }
        }
    } else {
        $flash = 'Unbekannte Aktion.';
    }

    $_SESSION['mc_flash'] = $flash;
    header('Location: /admin/mode_covers.php');
    exit;
}

$flash = (string)($_SESSION['mc_flash'] ?? '');
unset($_SESSION['mc_flash']);
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Spielmodus-Cover – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.7">
    <link rel="stylesheet" href="/css/admin-mode-covers.css?v=1">
</head>
<body>
<main class="page mode-covers-page">
    <p><a class="btn btn-ghost btn-small" href="/team.php">← Team-Funktionen</a></p>
    <header class="mode-covers-intro">
        <p class="mode-covers-eyebrow">ADMIN</p>
        <h1>Spielmodus-Cover</h1>
        <p class="muted">Lade ein Bild pro Spielmodus hoch. Das Cover wird direkt in der Spielmodus-Auswahl verwendet.</p>
        <p class="muted">PNG, JPG oder WebP · maximal 8 MB · höchstens 3840 × 2160 Pixel</p>
    </header>

    <?php if ($flash !== ''): ?>
        <p class="mode-covers-flash" role="status"><?= $h($flash) ?></p>
    <?php endif; ?>

    <section class="mode-covers-grid" aria-label="Spielmodi">
        <?php foreach ($modes as $key => $label):
            $cover = mc_cover_info($key, $uploadDir);
        ?>
            <article class="mode-cover-card">
                <div class="mode-cover-preview">
                    <?php if ($cover): ?>
                        <img src="<?= $h($cover['url']) ?>" alt="Cover für <?= $h($label) ?>">
                    <?php else: ?>
                        <span>Kein Cover</span>
                    <?php endif; ?>
                </div>
                <div class="mode-cover-content">
                    <div class="mode-cover-heading">
                        <h2><?= $h($label) ?></h2>
                        <span class="mode-cover-status"><?= $cover && $cover['uploaded'] ? 'Eigenes Cover' : ($cover ? 'Standard-Cover' : 'Noch kein Cover') ?></span>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="mode-cover-form">
                        <input type="hidden" name="csrf" value="<?= $h($_SESSION['mc_csrf']) ?>">
                        <input type="hidden" name="mode" value="<?= $h($key) ?>">
                        <input type="hidden" name="action" value="upload">
                        <label class="mode-cover-file">
                            <span>Bilddatei auswählen</span>
                            <input type="file" name="cover" accept="image/png,image/jpeg,image/webp" required>
                        </label>
                        <button class="btn btn-small" type="submit">Hochladen</button>
                    </form>
                    <?php if ($cover && $cover['uploaded']): ?>
                        <form method="post">
                            <input type="hidden" name="csrf" value="<?= $h($_SESSION['mc_csrf']) ?>">
                            <input type="hidden" name="mode" value="<?= $h($key) ?>">
                            <input type="hidden" name="action" value="reset">
                            <button class="btn btn-ghost btn-small" type="submit">Standard-Cover wiederherstellen</button>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
</main>
</body>
</html>
