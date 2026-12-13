<?php
// Version 1.1
require_once __DIR__ . "/i18n.php";
$lang = kr_lang();
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head><?php require_once __DIR__ . "/seo_lib.php"; ks_seo_head(); ?>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $lang === "en" ? "Terms of Service" : "Nutzungsbedingungen" ?> – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 700px; margin: 40px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 28px; line-height: 1.6; }
        h1 { margin-top: 0; }
        h2 { font-size: 18px; margin-top: 24px; color: #ffd23f; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/index.php"><?= $lang === "en" ? "← Back to the start page" : "← Zurück zur Startseite" ?></a> · <a href="/impressum.php"><?= $lang === "en" ? "Imprint" : "Impressum" ?></a> · <a href="/datenschutz.php"><?= $lang === "en" ? "Privacy Policy" : "Datenschutzerklärung" ?></a> · <?= kr_sprach_umschalter() ?></p>

<?php if ($lang === "en"): ?>
        <h1>Terms of Service</h1>

        <h2>1. Scope</h2>
        <p>
            These Terms of Service apply to the use of KittysQuiz at kittysquiz.app ("the Service"),
            including all game modes, rooms and account functions. By using the Service you agree to these terms.
        </p>

        <h2>2. The Service</h2>
        <p>
            KittysQuiz is a website where people can play quizzes and party games alone or together in rooms.
            Some game modes use a camera and microphone via LiveKit. Using these features is optional.
        </p>

        <h2>3. Accounts and sign-in</h2>
        <p>
            You can sign in with a third-party account (for example Discord, Google, GitHub, Steam, Twitch,
            Facebook, TikTok or Spotify) or play as a guest. You are responsible for keeping your sign-in
            details safe. You may link several sign-in providers to one KittysQuiz profile.
        </p>

        <h2>4. Acceptable use</h2>
        <p>You agree not to:</p>
        <ul>
            <li>harass, threaten or insult other players;</li>
            <li>post illegal content or content that infringes the rights of others;</li>
            <li>try to disrupt, hack or overload the Service, or to access data that is not yours;</li>
            <li>use automated tools or bots, unless the operator has explicitly allowed them.</li>
        </ul>

        <h2>5. Content</h2>
        <p>
            Quiz questions and other content you create remain yours. By submitting them you grant
            KittysQuiz the right to show them within the Service to the people you play with.
        </p>

        <h2>6. Availability and changes</h2>
        <p>
            The Service is provided as is. We may change, pause or discontinue features at any time.
            We may suspend or close accounts that break these terms.
        </p>

        <h2>7. Liability</h2>
        <p>
            We are liable without limitation for intent and gross negligence, and for injury to life, body or health.
            Otherwise we are only liable for breaches of essential contractual obligations, limited to the damage
            that is typical for this kind of contract.
        </p>

        <h2>8. Governing law</h2>
        <p>German law applies, excluding the UN Convention on Contracts for the International Sale of Goods.</p>

        <h2>9. Contact</h2>
        <p>
            Operator: Eliah Weichert, see the <a href="/impressum.php">Imprint</a>.<br>
            E-mail: <a href="mailto:contact@kittysquiz.app">contact@kittysquiz.app</a>
        </p>
<?php else: ?>
        <h1>Nutzungsbedingungen</h1>

        <h2>1. Geltungsbereich</h2>
        <p>
            Diese Nutzungsbedingungen gelten für die Nutzung von KittysQuiz unter kittysquiz.app („der Dienst“),
            einschließlich aller Spielmodi, Räume und Kontofunktionen. Mit der Nutzung des Dienstes stimmst du diesen Bedingungen zu.
        </p>

        <h2>2. Der Dienst</h2>
        <p>
            KittysQuiz ist eine Webseite, auf der Menschen allein oder gemeinsam in Räumen Quizze und Partyspiele spielen können.
            Einige Spielmodi nutzen Kamera und Mikrofon über LiveKit. Die Nutzung dieser Funktionen ist freiwillig.
        </p>

        <h2>3. Konten und Anmeldung</h2>
        <p>
            Du kannst dich mit einem Konto eines Drittanbieters anmelden (zum Beispiel Discord, Google, GitHub, Steam, Twitch,
            Facebook, TikTok oder Spotify) oder als Gast spielen. Du bist selbst dafür verantwortlich, deine Anmeldedaten sicher aufzubewahren.
            Du kannst mehrere Anmeldeanbieter mit einem KittysQuiz-Profil verknüpfen.
        </p>

        <h2>4. Erlaubte Nutzung</h2>
        <p>Du verpflichtest dich, nicht:</p>
        <ul>
            <li>andere Spielerinnen und Spieler zu belästigen, zu bedrohen oder zu beleidigen;</li>
            <li>rechtswidrige Inhalte oder Inhalte zu veröffentlichen, die Rechte anderer verletzen;</li>
            <li>den Dienst zu stören, zu hacken oder zu überlasten oder auf Daten zuzugreifen, die nicht dir gehören;</li>
            <li>automatisierte Werkzeuge oder Bots zu nutzen, sofern der Betreiber dies nicht ausdrücklich erlaubt hat.</li>
        </ul>

        <h2>5. Inhalte</h2>
        <p>
            Quizfragen und andere Inhalte, die du erstellst, bleiben deine. Mit dem Einreichen gibst du
            KittysQuiz das Recht, sie innerhalb des Dienstes den Personen zu zeigen, mit denen du spielst.
        </p>

        <h2>6. Verfügbarkeit und Änderungen</h2>
        <p>
            Der Dienst wird so bereitgestellt, wie er ist. Wir können Funktionen jederzeit ändern, pausieren oder einstellen.
            Konten, die gegen diese Bedingungen verstoßen, können wir sperren oder schließen.
        </p>

        <h2>7. Haftung</h2>
        <p>
            Wir haften unbeschränkt bei Vorsatz und grober Fahrlässigkeit sowie bei Verletzung von Leben, Körper oder Gesundheit.
            Im Übrigen haften wir nur bei der Verletzung wesentlicher Vertragspflichten, begrenzt auf den typischerweise vorhersehbaren Schaden.
        </p>

        <h2>8. Anwendbares Recht</h2>
        <p>Es gilt deutsches Recht unter Ausschluss des UN-Kaufrechts.</p>

        <h2>9. Kontakt</h2>
        <p>
            Betreiber: Eliah Weichert, siehe <a href="/impressum.php">Impressum</a>.<br>
            E-Mail: <a href="mailto:contact@kittysquiz.app">contact@kittysquiz.app</a>
        </p>
<?php endif; ?>
    </div>
</body>
</html>
<!-- Version 1.1 -->
