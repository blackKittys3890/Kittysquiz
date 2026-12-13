<?php
// Version 1.7
require_once __DIR__ . "/i18n.php";
$lang = kr_lang();
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head><?php require_once __DIR__ . "/seo_lib.php"; ks_seo_head(); ?>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $lang === "en" ? "Imprint" : "Impressum" ?> – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 700px; margin: 40px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 28px; line-height: 1.6; }
        h1 { margin-top: 0; }
        h2 { font-size: 18px; margin-top: 24px; color: #ffd23f; }
        .platzhalter { background: #ffd23f; color: #2a1b00; padding: 0 4px; border-radius: 4px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/index.php"><?= $lang === "en" ? "← Back to the start page" : "← Zurück zur Startseite" ?></a> · <a href="/datenschutz.php"><?= $lang === "en" ? "Privacy Policy" : "Datenschutzerklärung" ?></a> · <a href="/kontakt.php"><?= $lang === "en" ? "Contact form" : "Kontaktformular" ?></a> · <?= kr_sprach_umschalter() ?></p>

<?php if ($lang === "en"): ?>
        <h1>Imprint</h1>

        <h2>Information according to § 5 DDG (German Digital Services Act)</h2>
        <p>
            Eliah Weichert<br>
            c/o Impressumservice Dein-Impressum<br>
            Stettiner Str. 41<br>
            35410 Hungen<br>
            Germany
        </p>

        <h2>Contact</h2>
        <p>E-mail: <a href="mailto:contact@kittysquiz.app">contact@kittysquiz.app</a></p>

        <h2>Liability for content</h2>
        <p>
            The content of this site was created with the greatest care. I do not guarantee that the content is
            correct, complete or up to date.
        </p>

        <h2>Image credits</h2>
        <p>
            The game mode images and our own badges were created with the AI image generator Google Gemini and then edited.
            Brand logos of providers such as Discord, Google, Steam or GitHub are not affected.
        </p>

        <h2>Liability for links</h2>
        <p>
            This site may contain links to external websites over whose content I have no influence.
            The operators of the linked pages are solely responsible for their content.
        </p>
<?php else: ?>
        <h1>Impressum</h1>

        <h2>Angaben gemäß § 5 DDG</h2>
        <p>
            Eliah Weichert<br>
            c/o Impressumservice Dein-Impressum<br>
            Stettiner Str. 41<br>
            35410 Hungen<br>
            Deutschland
        </p>

        <h2>Kontakt</h2>
        <p>E-Mail: <a href="mailto:contact@kittysquiz.app">contact@kittysquiz.app</a></p>

        <h2>Haftung für Inhalte</h2>
        <p>
            Die Inhalte dieser Seite wurden mit größter Sorgfalt erstellt. Für die Richtigkeit,
            Vollständigkeit und Aktualität der Inhalte übernehme ich keine Gewähr.
        </p>

        <h2>Bildnachweis</h2>
        <p>
            Die Spielmodus-Bilder und die eigenen Abzeichen wurden mit dem KI-Bildgenerator Google Gemini erstellt und anschließend bearbeitet.
            Markenlogos von Anbietern wie Discord, Google, Steam oder GitHub sind davon nicht betroffen.
        </p>

        <h2>Haftung für Links</h2>
        <p>
            Diese Seite kann Links zu externen Websites enthalten, auf deren Inhalte ich keinen Einfluss habe.
            Für die Inhalte der verlinkten Seiten sind ausschließlich deren Betreiber verantwortlich.
        </p>
<?php endif; ?>
    </div>
</body>
</html>
<!-- Version 1.7 -->