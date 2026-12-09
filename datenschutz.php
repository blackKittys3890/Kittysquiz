<?php
// Version 1.18
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Datenschutzerklärung – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 700px; margin: 40px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 28px; line-height: 1.6; }
        h1 { margin-top: 0; }
        h2 { font-size: 18px; margin-top: 24px; color: #ffd23f; }
        h3 { font-size: 15px; margin-top: 16px; color: #9ff0ff; }
        ul { padding-left: 20px; }
        li { margin-bottom: 6px; }
        .platzhalter { background: #ffd23f; color: #2a1b00; padding: 0 4px; border-radius: 4px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/index.php">← Zurück zur Startseite</a> · <a href="/impressum.php">Impressum</a></p>

        <h1>Datenschutzerklärung</h1>

        <h2>1. Verantwortliche Stelle</h2>
        <p>
            Verantwortlich für die Datenverarbeitung auf dieser Website ist:
        </p>
        <p>
            Eliah Weichert<br>
            c/o Impressumservice Dein-Impressum<br>
            Stettiner Str. 41<br>
            35410 Hungen<br>
            Deutschland<br>
            E-Mail: <a href="mailto:contact@kittysquiz.app">contact@kittysquiz.app</a>
        </p>

        <h2>2. Überblick</h2>
        <p>
            KittysQuiz ist ein Quiz- und Spielportal für Gruppen. Spieler melden sich an, treten Räumen bei und
            spielen gemeinsam, optional mit Kamera und Mikrofon. Im Folgenden erfahren Sie, welche Daten dabei
            verarbeitet werden, warum und wie lange.
        </p>

        <h2>3. Hosting und Server-Logdateien</h2>
        <p>
            Die Website wird bei der <strong>Hetzner Online GmbH</strong> (Industriestr. 25, 91710 Gunzenhausen) gehostet.
            Beim Aufruf der Seiten erfasst der Server technisch notwendige Daten wie IP-Adresse, Datum und Uhrzeit,
            aufgerufene Seite und Browser-Kennung. Details finden Sie in der Datenschutzerklärung von Hetzner:
            <a href="https://www.hetzner.com/de/legal/privacy-policy/" target="_blank" rel="noopener">https://www.hetzner.com/de/legal/privacy-policy/</a>.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO (sicherer und stabiler Betrieb der Website).
        </p>
        <p>
            Die Spieldaten werden in einer Datenbank bei der Hetzner Online GmbH gespeichert. Die Datenbank-Server stehen in Deutschland.
        </p>

        <h2>4. Anmeldung</h2>
        <p>
            Sie können sich auf vier Wegen anmelden. Die Anmeldung ist freiwillig. Ohne Anmeldung können Sie nicht spielen.
        </p>

        <h3>a) Anmeldung mit Discord</h3>
        <p>
            Bei der Anmeldung mit Discord übermittelt Discord (Discord Inc., USA) an uns Ihre Discord-ID, Ihren
            Benutzernamen, Ihr Profilbild und, falls vorhanden, Ihre Profil-Dekoration. Wir speichern diese Angaben,
            um Ihr Spielerprofil im Raum anzuzeigen. Wenn Sie im Discord-Bildschirm zustimmen, nehmen wir Sie außerdem in den KittysQuiz-Discord-Server auf (Berechtigung „Einem Server hinzufügen“). Dafür nutzen wir Ihren Zugriffs-Token nur einmal und speichern ihn nicht. Zusätzlich fragen wir die E-Mail-Adresse Ihres Discord-Kontos ab, sofern Sie
            sie bei Discord bestätigt haben und sie bei uns noch nicht verwendet wird (siehe Abschnitt 4d).
        </p>

        <h3>b) Anmeldung mit Google</h3>
        <p>
            Bei der Anmeldung mit Google übermittelt Google LLC (USA) Ihren Namen und Ihr Profilbild an uns. Wir speichern
            diese Angaben, um Ihr Spielerprofil anzuzeigen. Zusätzlich übermittelt Google die E-Mail-Adresse Ihres Google-Kontos,
            sofern sie bestätigt ist und bei uns noch nicht verwendet wird (siehe Abschnitt 4d).
        </p>

        <h3>b2) Anmeldung mit GitHub, Steam, Twitch oder Facebook</h3>
        <p>
            Bei der Anmeldung über GitHub (GitHub Inc., USA),
            Steam (Valve Corporation, USA), Twitch (Twitch Interactive, Inc., USA) oder Facebook (Meta Platforms, Inc., USA) übermittelt der jeweilige Anbieter Ihren Anzeigenamen
            und, soweit verfügbar, Ihr Profilbild an uns. Bei GitHub erhalten wir Ihre E-Mail-Adresse nur,
            wenn sie dort bestätigt ist und bei uns noch nicht verwendet wird (siehe Abschnitt 4d). Steam übermittelt
            keine bestätigte E-Mail-Adresse. Diese fragen wir in der Lobby bei Bedarf ab. Die Angaben dienen allein dem Spielerprofil.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>

        <h3>b3) Creator-Badges</h3>
        <p>
            Mit einem Creator-Code speichern wir, welchen Creator Sie unterstützen, damit das Creator-Badge angezeigt werden kann.
            Creator, die ihr Badge gestalten, speichern wir mit ihrem Anzeigenamen, ihrer Gestaltung und ggf. dem hochgeladenen Bild.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>

        <h3>c) Lokales Konto</h3>
        <p>
            Bei einem lokalen Konto speichern wir Ihren gewählten Benutzernamen, Ihre E-Mail-Adresse, optional ein
            von Ihnen hochgeladenes Profilbild und Ihr Passwort. Das Passwort wird nur als nicht umkehrbarer Hash (bcrypt-Verfahren
            über PHP <code>password_hash</code>) gespeichert, nie im Klartext.
        </p>

        <h3>d) E-Mail-Adresse</h3>
        <p>
            Für jedes Konto speichern wir eine E-Mail-Adresse. Sie wird bei lokalen Konten bei der Registrierung angegeben.
            Bei Discord- und Google-Konten übernehmen wir die bestätigte Adresse des Anbieters. Ist keine vorhanden oder
            schon bei uns verwendet, fragen wir sie direkt ab.
            Wir nutzen sie ausschließlich, um Ihnen den Zugang zurückzusetzen und wichtige Hinweise zum Konto zu senden.
            Die Angabe ist Pflicht, um die Seite zu nutzen. Eine Weitergabe an Dritte erfolgt nicht.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>

        <h3>e) Anmeldung mit Vector</h3>
        <p>
            Bei der Anmeldung mit Vector übermittelt der Anbieter des Vector-Logins, Skyler Rothenbächer, an uns
            Ihre Vector-Kennung, Ihren Namen, Ihr Profilbild und, sofern bestätigt, Ihre E-Mail-Adresse. Die Anmeldung erfolgt
            über ein Widget, das Sie mit einem QR-Code oder einer Weiterleitung nutzen. Wir speichern diese Angaben, um Ihr
            Spielerprofil anzuzeigen. Die E-Mail-Adresse behandeln wir wie in Abschnitt 4d. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>

        <p>
            Rechtsgrundlage für die Anmeldung ist Art. 6 Abs. 1 lit. b DSGVO (Nutzung der Spielfunktionen).
        </p>

        <h2>5. Sitzung und Cookies</h2>
        <p>
            Nach der Anmeldung setzen wir ein Sitzungs-Cookie, damit Sie angemeldet bleiben. Dieses Cookie ist technisch
            zwingend nötig und wird beim Abmelden bzw. nach Ende der Sitzung gelöscht.
            Wenn Sie „Angemeldet bleiben“ wählen, setzen wir zusätzlich ein Cookie <code>kr_remember</code>. Es enthält
            einen zufälligen Schlüssel, der 30 Tage gültig ist. In der Datenbank speichern wir davon nur einen nicht
            umkehrbaren Hash sowie die Angaben zu Ihrem Konto. Beim Abmelden wird das Cookie gelöscht. Die Nutzung
            ist freiwillig und erfolgt auf Ihre Entscheidung hin. Im Browser speichern wir außerdem
            kleine Einstellungen (z. B. den zuletzt besuchten Raum und die Ton-Einstellung). Diese liegen nur auf Ihrem
            Gerät im sogenannten Local Storage und werden nicht an uns übertragen. Rechtsgrundlage ist § 25 Abs. 2 TDDDG
            sowie Art. 6 Abs. 1 lit. f DSGVO.
        </p>

        <h2>6. Spielräume und Spieldaten</h2>
        <p>
            Wenn Sie einem Raum beitreten, speichern wir Ihre Discord-ID bzw. Kontokennung, Ihren Anzeigenamen,
            Ihr Profilbild, Ihre Team-Zuordnung, Ihre Punkte und Spielergebnisse sowie den Zeitpunkt Ihrer letzten
            Aktivität im Raum. Die Daten dienen allein dem Spielbetrieb.
            Bei Stadt Land Fluss speichern wir außerdem Ihre eingetragenen Antworten und Ihre Bewertungen (Up- und Downvotes) für die Dauer des Raums.
            Bei Montagsmaler speichern wir die Striche der Zeichnungen, die Rateversuche im Chat sowie die Treffer Ihres Teams für die Dauer des Raums.
        </p>
        <p>
            <strong>Speicherdauer:</strong> Räume und die zugehörigen Spieldaten werden 30 Tage nach ihrer Erstellung
            automatisch gelöscht. Benutzerkonten bleiben bestehen, bis Sie deren Löschung verlangen.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>

        <h2>7. Kamera und Mikrofon</h2>
        <p>
            Im Spiel können Sie Ihre Kamera und Ihr Mikrofon aktivieren. Das geschieht nur auf Ihren Klick hin und Sie
            können es jederzeit wieder ausschalten. Ihr Bild und Ton werden direkt zwischen den Teilnehmenden des Raums
            übertragen (Peer-to-Peer-Verbindung über WebRTC). Wir speichern keine Bild- oder Tonaufnahmen.
        </p>
        <p>
            Für den Verbindungsaufbau nutzt der Browser einen öffentlichen STUN-Server von Google (stun.l.google.com).
            Dabei wird Ihre IP-Adresse an Google übermittelt. Rechtsgrundlage ist Ihre Einwilligung durch die Aktivierung
            von Kamera oder Mikrofon (Art. 6 Abs. 1 lit. a DSGVO).
        </p>

        <h2>8. Videodienst LiveKit</h2>
        <p>
            Für die Videoverbindung nutzen wir den Dienst LiveKit Cloud der LiveKit Inc. (USA). Dabei erhält der Dienst
            einen Verbindungs-Token, Ihre IP-Adresse und technische Verbindungsdaten. Der Server steht in
            den Vereinigten Staaten von Amerika (USA). Mit dem Anbieter besteht ein Vertrag zur
            Auftragsverarbeitung nach Art. 28 DSGVO. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b und lit. f DSGVO.
        </p>

        <h2>9. Externe Dienste im Browser</h2>
        <p>
            Die Seite lädt Profilbilder vom Discord-CDN (cdn.discordapp.com), eine Bibliothek vom CDN jsDelivr
            (cdn.jsdelivr.net) und auf der Anmeldeseite das Script des Vector-Logins (europe-west3-jarvis-konto.cloudfunctions.net).
            Beim Laden dieser Inhalte wird Ihre IP-Adresse an die jeweiligen Anbieter übermittelt.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO (Darstellung und Funktion der Seite).
        </p>

        <h2>10. Weitergabe an Dritte</h2>
        <p>
            Eine Weitergabe Ihrer Daten erfolgt nur, soweit dies für den Betrieb der Seite nötig ist (Hosting, Datenbank,
            Mailversand, Videodienst, Anmeldedienste) oder gesetzlich vorgeschrieben ist. Hosting, Datenbank und Mailversand
            erfolgen über die Hetzner Online GmbH. Eine Weitergabe zu Werbezwecken findet nicht statt.
        </p>

        <h2>11. Einladungen und Erinnerungen per E-Mail</h2>
        <p>
            Der Host eines Raums kann Personen per E-Mail einladen oder ihnen zu einem Termin eine Erinnerung schicken.
            Dafür gibt er die E-Mail-Adressen der Empfänger ein. Wir speichern dabei:
        </p>
        <ul>
            <li>die E-Mail-Adresse des Empfängers,</li>
            <li>den Raum-Code,</li>
            <li>die interne Kennung des Hosts,</li>
            <li>den Zeitpunkt des Versands bzw. der geplanten Erinnerung.</li>
        </ul>
        <p>
            Der Empfänger erhält eine einmalige Einladung bzw. Erinnerung mit einem Link zum Raum. Der Versand erfolgt
            über den Mailserver von Hetzner (Absender noreply@kittysquiz.app). Die Versandmails enthalten keine Werbung.
            Ein Host darf in 24 Stunden höchstens 20 Mails auslösen. Die Angaben zu Einladungen und Erinnerungen werden
            nach 30 Tagen gelöscht. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO (Durchführung des Spiels) sowie
            Art. 6 Abs. 1 lit. f DSGVO (Schutz vor Missbrauch des Versands).
        </p>
        <p>
            Wenn Sie als Empfänger keine Einladung mehr möchten, antworten Sie auf die Mail oder schreiben Sie an die
            oben genannte Kontaktadresse. Wir entfernen die Adresse dann aus unseren Daten. Über den Link „Keine weiteren
            Einladungen per E-Mail“ in jeder Einladungs- und Erinnerungsmail können Sie sich direkt abmelden.
        </p>

        <h2>12. Ideen</h2>
        <p>
            Du kannst Ideen für das Spiel einreichen, auf der Webseite oder über den Discord-Server. Dabei speichern wir
            den Ideentext und den Namen, unter dem du angemeldet bist oder im Discord auftrittst. Die Ideen nutzen wir
            ausschließlich, um das Spiel weiterzuentwickeln. Eine Weitergabe an Dritte erfolgt nicht.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. a DSGVO (deine Einreichung ist freiwillig). Ideen werden gespeichert,
            bis sie umgesetzt oder verworfen sind. Auf Wunsch entfernen wir deine Idee gern vorher.
        </p>

        <h2>13. Discord-Server und Bot</h2>
        <p>
            Auf dem öffentlichen Discord-Server von KittysQuiz verarbeitet unser Bot die Befehle, die Mitglieder
            ausführen (z. B. /idee). Dabei sieht der Bot den Benutzernamen und den Befehlsinhalt. Der Server selbst unterliegt
            den Datenschutzbestimmungen von Discord Inc. (USA). Wir betreiben den Bot auf eigener Infrastruktur, die Daten
            werden nur für die Funktion des Servers genutzt. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b und lit. f DSGVO.
            Haben Sie Ihr Discord-Konto mit KittysQuiz verknüpft, vergeben wir auf dem Server Rollen (Verifiziert und Discord sowie, je nach Ihren Badges, Google, Vector, Lehrer, VIP und Premium). Die Rollen entfernen wir, sobald die Verknüpfung getrennt wird oder das Badge wegfällt, etwa wenn Premium abläuft. Dafür gleichen wir die Rollen einmal täglich ab.
        </p>

        <h2>14. Profilbilder und verknüpfte Konten</h2>
        <p>
            Du kannst ein Profilbild wählen: ein eigenes Bild, ein Standardbild oder das Bild deines Discord- bzw.
            Google-Kontos. Eigene Bilder speichern wir auf unserem Server. Die Bild-Adressen deiner Discord- und
            Google- und Vector-Konten speichern wir ebenfalls. Discord-, Google- und Vector-Bilder werden von den Servern dieser Anbieter geladen,
            dabei wird deine IP-Adresse an sie übermittelt. Wir speichern außerdem einen Verlauf deiner bisher genutzten Bilder,
            damit du sie wiederverwenden kannst. Du kannst Bilder jederzeit ersetzen und einzelne verknüpfte Konten trennen.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>
        <p>
            Mehrere Anmeldungen (Discord, Google, lokal) können zu einem Profil verbunden werden. Dazu speichern wir die
            interne Kennung jeder verbundenen Anmeldung. Beim Löschen des Kontos werden alle zugehörigen Angaben entfernt.
        </p>

        <h2>15. Spendenseite (whydonate)</h2>
        <p>
            In der Fußzeile verlinken wir auf unsere Unterstützungsseite bei <strong>whydonate.com</strong>
            (Betreiber: Whydonate, Deutschland). Die Seite wird erst geöffnet, wenn Sie auf den Link klicken.
            Dort gelten die Datenschutzbestimmungen von whydonate, die Sie direkt auf deren Seite einsehen können.
            Wir erhalten dabei nur die Angaben, die Sie auf der Spendenseite selbst machen.
            Rechtsgrundlage für den Aufruf der Seite ist Art. 6 Abs. 1 lit. f DSGVO (Hinweis auf Unterstützungsmöglichkeiten).
        </p>

        <h2>16. Ihre Rechte</h2>
        <p>
            Sie haben das Recht auf Auskunft über Ihre gespeicherten Daten, auf Berichtigung, Löschung und
            Einschränkung der Verarbeitung sowie auf Datenübertragbarkeit. Erteilte Einwilligungen können Sie
            jederzeit mit Wirkung für die Zukunft widerrufen. Außerdem können Sie der Verarbeitung auf Grundlage
            berechtigter Interessen widersprechen.
        </p>
        <p>
            Zur Ausübung Ihrer Rechte wenden Sie sich bitte an die oben genannte Kontaktadresse. Sie haben zudem das Recht,
            sich bei einer Datenschutz-Aufsichtsbehörde zu beschweren. Zuständig ist für Baden-Württemberg der
            Landesbeauftragte für den Datenschutz und die Informationsfreiheit.
        </p>

        <h2>17. Freundesystem</h2>
        <p>
            Angemeldete Nutzer können sich gegenseitig als Freunde hinzufügen. Dafür suchen Sie nach dem Benutzernamen (@-Name)
            oder dem Anzeigenamen einer anderen Person. Für andere angemeldete Nutzer sind dabei Anzeigename, @-Name und Profilbild
            sichtbar. Wir speichern Freundschaftsanfragen und bestehende Freundschaften mit den internen Kennungen der beteiligten
            Konten und dem Zeitpunkt. Anfragen können Sie annehmen, ablehnen oder zurückziehen, Freundschaften beenden Sie selbst.
            Offene Anfragen zeigen wir Ihnen in der Lobby an. Ihr Spielerprofil mit Anzeigename, @-Name, Profilbild und
            Badges können andere angemeldete Nutzer aufrufen. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>
        <p>
            Außerdem sehen Sie auf der Freunde-Seite, welche Ihrer Freundinnen und Freunde gerade in einem Raum spielen. Dafür
            wird der Zeitpunkt der letzten Aktivität im Raum (ca. 60 Sekunden) genutzt. Einladungen in Ihren Raum werden gespeichert,
            bis sie beantwortet werden oder der Raum endet.
        </p>
        <p>
            Auf der Freunde-Seite können Sie einstellen, dass Sie per E-Mail benachrichtigt werden, wenn Ihnen jemand eine
            Freundschaftsanfrage schickt. Diese Einstellung ist standardmäßig ausgeschaltet. Nur wenn Sie sie einschalten,
            senden wir die Mail an die bei uns hinterlegte E-Mail-Adresse, Absender noreply@kittysquiz.app. Die Mail enthält den
            Anzeigenamen der anfragenden Person und einen Link zur Freunde-Seite. Ihre Einwilligung können Sie dort jederzeit
            widerrufen. Rechtsgrundlage ist Art. 6 Abs. 1 lit. a DSGVO.
        </p>

        <h2>18. Kontaktformular</h2>
        <p>
            Über das Kontaktformular können Sie uns schreiben. Wir verarbeiten dabei Ihren Namen, Ihre E-Mail-Adresse und Ihre
            Nachricht, um Ihre Anfrage zu beantworten. Die Nachricht wird per E-Mail an uns weitergeleitet. Rechtsgrundlage ist
            Art. 6 Abs. 1 lit. b DSGVO bzw. lit. f DSGVO (Bearbeitung Ihrer Anfrage).
        </p>

        <h2>19. Schulnutzung und Gäste</h2>
        <p>
            Lehrkräfte können Räume für den Unterricht anlegen und einen Gast-Link an ihre Schülerinnen und Schüler weitergeben.
            Gäste geben nur einen Namen ein und brauchen kein Konto. Dieser Name wird ausschließlich für die laufende Runde
            verwendet. Gäste werden nicht in der Spielhistorie gespeichert. Inaktive Gäste werden nach 6 Stunden aus den Räumen
            entfernt. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO (Durchführung des Unterrichts).
        </p>
        <p>
            Die Verantwortung für den Einsatz im Unterricht, insbesondere für die Information der Schülerinnen und Schüler und
            ihrer Eltern, liegt bei der jeweiligen Schule bzw. Lehrkraft.
        </p>
        <p>
            Lehrkräfte können Ergebnisse ihrer eigenen Räume (Teamnamen, Punkte und Mitglieder) einsehen und als CSV-Datei
            herunterladen. Diese Daten dienen der Auswertung im Unterricht.
        </p>

        <h2>20. Passwort zurücksetzen und Erfolge</h2>
        <p>
            Wer ein lokales Konto hat und das Passwort vergessen hat, kann einen Link zum Zurücksetzen anfordern. Dafür verarbeiten
            wir die bei uns hinterlegte E-Mail-Adresse und einen zeitlich begrenzten, nur gespeicherten Prüfwert des Links (1 Stunde
            gültig, einmal verwendbar). Das Passwort wird nur als Hash gespeichert. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>
        <p>
            Im Spielerprofil zeigen wir angemeldeten Nutzern Erfolge, die sich aus der Anzahl gespielter Runden, Siege und
            Punkte in der Spielhistorie ergeben. Es werden keine zusätzlichen Daten dafür gespeichert. Rechtsgrundlage ist
            Art. 6 Abs. 1 lit. b DSGVO.
        </p>

        <h2>21. Zwei-Faktor-Anmeldung und Abmeldung von E-Mails</h2>
        <p>
            Wer ein lokales Konto hat, kann die Zwei-Faktor-Anmeldung (TOTP) freiwillig einrichten. Dafür speichern wir einen
            geheimen Schlüssel, der in Ihrer Authenticator-App hinterlegt wird. Zusätzlich erzeugen wir acht Backup-Codes, die
            nur einmal angezeigt werden. Wir speichern davon ausschließlich Prüfwerte (Hashes), keine Klartext-Codes. Rechtsgrundlage
            ist Art. 6 Abs. 1 lit. b DSGVO sowie Art. 6 Abs. 1 lit. f DSGVO (Schutz des Kontos).
        </p>
        <p>
            Wenn Sie den Schlüssel oder die Backup-Codes verlieren, können Sie sich nur mit dem Passwort anmelden, sofern die
            Zwei-Faktor-Anmeldung nicht zurückgesetzt wurde. Die Einrichtung können Sie in der Lobby jederzeit neu vornehmen.
        </p>
        <p>
            Wer keine Einladungen oder Erinnerungen per E-Mail mehr erhalten möchte, kann sich über den Abmelde-Link in der Mail
            abmelden. Dafür speichern wir die E-Mail-Adresse in einer Abmeldeliste, damit wir keine weiteren Mails an diese
            Adresse versenden. Die Abmeldung betrifft keine Bestätigungs- oder Passwortmails. Rechtsgrundlage ist Art. 6 Abs. 1
            lit. f DSGVO (Wunsch der Empfänger, keine weiteren Mails zu erhalten).
        </p>

        <h2>22. API-Schlüssel für KI-Anbieter</h2>
        <p>
            Angemeldete Konten können eigene Schlüssel von KI-Anbietern (z. B. Groq, Google Gemini, Anthropic Claude,
            OpenAI ChatGPT oder DeepSeek) in ihrem Profil hinterlegen. Der Schlüssel wird verschlüsselt gespeichert, der
            Klartext wird nach dem Speichern nicht mehr angezeigt. Wir nutzen den Schlüssel ausschließlich, um Anfragen
            in deinem Auftrag an den jeweiligen Anbieter zu senden, zum Beispiel zum Erstellen von Quizfragen. Dabei
            können Inhalte deiner Anfrage an den Anbieter übermittelt werden. Dessen Datenschutzhinweise gelten dafür.
            Die Abrechnung erfolgt über dein Konto beim Anbieter. Du kannst den Schlüssel jederzeit in deinem Profil löschen.
        </p>
        <p>
            Im Spielmodus Montagsmaler wird ein Rateversuch nur dann an Groq gesendet, wenn er dem gesuchten Begriff
            ähnlich, aber nicht gleich ist. Dabei werden der gesuchte Begriff und der Versuch übermittelt, sonst nichts.
            Genutzt wird der eigene Schlüssel des Spielers oder, falls keiner hinterlegt ist, der Schlüssel des Betreibers
            mit strengeren Grenzen pro Runde und Spiel.
            Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.
        </p>

        <h2>23. Stand</h2>
        <p>
            Diese Datenschutzerklärung ist aktuell gültig. Wir passen sie an, sobald sich Funktionen oder Dienste ändern.
        </p>
        <p>
            <strong>Letztes Update:</strong> 9. Dezember 2026 um 22:10 Uhr</p>
    </div>
</body>
</html>
<!-- Version 1.18 -->