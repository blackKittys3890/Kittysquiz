<?php
// Version 1.3
// Creator gestaltet das eigene Badge: Vorlage (Symbol, Farbe, Text) oder eigenes Bild.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/i18n.php';
require_once dirname(__DIR__) . '/creator/creator_lib.php';
kr_lang();

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$key = (string)$user['id'];

$c = creator_by_user($key);
if (!$c || (int)$c['aktiv'] !== 1) {
    http_response_code(403);
    exit(htmlspecialchars(t('creator.nur_creator')) . ' <a href="/profile/index.php">' . htmlspecialchars(t('creator.zurueck')) . '</a>');
}

$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aktion = $_POST['action'] ?? 'design';
    if ($aktion === 'creator_links') {
        if (creator_links_speichern((int)$c['id'], $_POST) === null) {
            $msg = kr_lang() === 'en' ? 'Links saved.' : 'Links gespeichert.';
        } else {
            $err = kr_lang() === 'en'
                ? 'Invalid link: use https and the domain of the platform.'
                : 'Ungültiger Link: nur https und die Domain der Plattform.';
        }
    } elseif ($aktion === 'creator_profil') {
        if (creator_profil_speichern((int)$c['id'], $_POST) === null) {
            $msg = kr_lang() === 'en' ? 'Profile saved.' : 'Profil gespeichert.';
        } else {
            $err = kr_lang() === 'en' ? 'Please choose a valid content language.' : 'Bitte wähle eine gültige Content-Sprache.';
        }
    } else {
        $fehler = creator_design_speichern((int)$c['id'], $_POST, $_FILES['badge_bild'] ?? null);
        if ($fehler === null) {
            $msg = t('creator.gespeichert');
        } else {
            $err = t('creator.' . $fehler);
        }
    }
    $c = creator_by_user($key);
}
$creatorLinks = creator_links_laden((int)$c['id']);
$farbe = preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c['badge_color']) ? $c['badge_color'] : '#f5a623';
?>
<!DOCTYPE html>
<html lang="<?= kr_lang() ?>">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars(t('creator.gestalten')) ?> – KittysQuiz</title>
    <link rel="stylesheet" href="/css/base.css?v=1.4">
    <link rel="stylesheet" href="/css/lobby.css?v=1.1">
</head>
<body>
<div class="page">
    <header class="topbar">
        <div class="brand"><?= htmlspecialchars(t('creator.gestalten')) ?></div>
        <a class="btn btn-ghost btn-small" href="/profile/index.php"><?= htmlspecialchars(t('creator.zurueck')) ?></a>
    </header>

    <section class="card">
        <p class="muted"><?= htmlspecialchars(t('creator.gestalten_text')) ?></p>
        <?php if ($msg): ?><p class="ok"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
        <?php if ($err): ?><p class="error"><?= htmlspecialchars($err) ?></p><?php endif; ?>

        <p><strong><?= htmlspecialchars(t('creator.vorschau')) ?>:</strong> <?= creator_badge_html((int)$c['id'], false) ?></p>

        <form method="post" enctype="multipart/form-data" class="invite-form">
            <label><?= htmlspecialchars(t('creator.name')) ?>
                <input type="text" name="name" maxlength="60" value="<?= htmlspecialchars((string)$c['name']) ?>">
            </label>

            <label><?= htmlspecialchars(t('creator.modus')) ?>
                <select name="badge_mode">
                    <option value="vorlage" <?= $c['badge_mode'] === 'vorlage' ? 'selected' : '' ?>><?= htmlspecialchars(t('creator.modus_vorlage')) ?></option>
                    <option value="bild" <?= $c['badge_mode'] === 'bild' ? 'selected' : '' ?>><?= htmlspecialchars(t('creator.modus_bild')) ?></option>
                </select>
            </label>

            <label><?= htmlspecialchars(t('creator.farbe')) ?>
                <input type="color" name="badge_color" value="<?= htmlspecialchars($farbe) ?>">
            </label>

            <label><?= htmlspecialchars(t('creator.symbol')) ?>
                <select name="badge_vorlage">
                    <?php foreach (KR_CREATOR_VORLAGEN as $schl => $zeichen): ?>
                        <option value="<?= htmlspecialchars($schl) ?>" <?= $c['badge_vorlage'] === $schl ? 'selected' : '' ?>><?= htmlspecialchars($zeichen) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label><?= htmlspecialchars(t('creator.text')) ?>
                <input type="text" name="badge_text" maxlength="4" value="<?= htmlspecialchars((string)$c['badge_text']) ?>">
            </label>

            <label><?= htmlspecialchars(t('creator.bild')) ?>
                <input type="file" name="badge_bild" accept="image/png,image/jpeg,image/webp">
            </label>

            <button type="submit" class="btn btn-block"><?= htmlspecialchars(t('creator.speichern')) ?></button>
        </form>
    </section>

    <section class="card">
        <h2><?= kr_lang() === 'en' ? 'Your links' : 'Deine Links' ?></h2>
        <p class="muted"><?= kr_lang() === 'en' ? 'Only https links to the platform. Leave a field empty to remove it.' : 'Nur https-Links zur Plattform. Ein leeres Feld entfernt den Link.' ?></p>
        <form method="post" class="invite-form">
            <input type="hidden" name="action" value="creator_links">
            <?php foreach (array_keys(KR_CREATOR_PLATTFORMEN) as $pl): ?>
                <label><?= htmlspecialchars(ucfirst($pl)) ?>
                    <input type="url" name="links[<?= htmlspecialchars($pl) ?>]" maxlength="255" placeholder="https://" value="<?= htmlspecialchars($creatorLinks[$pl] ?? '') ?>">
                </label>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-block"><?= kr_lang() === 'en' ? 'Save links' : 'Links speichern' ?></button>
        </form>
    </section>

    <section class="card">
        <h2><?= kr_lang() === 'en' ? 'Your profile on the social page' : 'Dein Profil auf der Social-Seite' ?></h2>
        <form method="post" class="invite-form">
            <input type="hidden" name="action" value="creator_profil">
            <label><?= kr_lang() === 'en' ? 'Description (German)' : 'Beschreibung (Deutsch)' ?>
                <textarea name="beschreibung_de" maxlength="300" rows="3"><?= htmlspecialchars($c['beschreibung_de'] ?? '') ?></textarea>
            </label>
            <label><?= kr_lang() === 'en' ? 'Description (English)' : 'Beschreibung (Englisch)' ?>
                <textarea name="beschreibung_en" maxlength="300" rows="3"><?= htmlspecialchars($c['beschreibung_en'] ?? '') ?></textarea>
            </label>
            <label><?= kr_lang() === 'en' ? 'Content language' : 'Content-Sprache' ?>
                <select name="content_sprache">
                    <?php foreach (KR_CREATOR_CONTENT_SPRACHEN as $schl => $name): ?>
                        <option value="<?= htmlspecialchars($schl) ?>" <?= (($c['content_sprache'] ?? 'de') === $schl) ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="btn btn-block"><?= kr_lang() === 'en' ? 'Save profile' : 'Profil speichern' ?></button>
        </form>
    </section>
</div>
</body>
</html>
