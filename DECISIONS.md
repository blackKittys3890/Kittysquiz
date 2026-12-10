# Entscheidungen – Neue Spielmodi für KittysQuiz

Stand: 2026-12-09

## Grundsatz
- Die Modi werden in das bestehende KittysQuiz eingebaut, nicht als neue Plattform.
- Stack bleibt PHP 8 + PDO + MySQL. Begründung: Der gesamte Server, das Hosting, Login (Discord/Google/Steam/Twitch) und das Modus-System laufen bereits darauf. Ein zweiter Stack (Node/Socket.io) würde Login und Hosting doppelt brauchen.
- Echtzeit läuft wie bei den bestehenden Modi über kurzes Polling (ca. 1–2 s) statt WebSockets. Das ist bei 10–30 Spielern auf Handys stabil.
- Jeder Modus ist ein eigener Ordner unter `modes/<name>/` mit Seite, API, Hilfsbibliothek und automatisch angelegten Tabellen (`<name>_schema()`), wie Stadt Land Fluss und Montagsmaler.
- Neue Modi werden in die bestehenden Stellen eingetragen: `hs_mode_urls()`, `hs_mode_labels()`, `modus_auswahl.php`, Lobby-Map, Board-/Herzen-/Dumm-drauf-/Eingeschult-Weiterleitungen, `PAGES`-Maps, Admin-Modusliste und Freunde-Einladungen.
- Modus-Freischaltung über `kr_modes` (Admin) wie bei allen anderen Modi.

## Modus-Liste aus der Anweisung

| # | Name im Spiel | Status | Hinweis |
|---|---|---|---|
| 1 | Imposter-Wortspiel | offen | 250+ Begriffe, Impostor, Last-Chance-Wort-Guess |
| 2 | Werwolf | **vorhanden** | Machbarkeits-Check: Modus existiert bereits und läuft. Wird nicht neu gebaut. |
| 3 | 2 Wahrheiten, 1 Lüge | offen | Bus-Edition |
| 4 | Kategorien-Bombe | offen | Timer, Minuspunkte |
| 5 | Stille Post Extrem | offen | Canvas, 4 Sub-Modi |
| 6 | Wer würde eher…? | **in Arbeit** | erster Modus dieser Serie |
| 7 | Stadt, Land, Lüge | offen | Variante von Stadt Land Fluss (vorhanden), Imposter-Kategorien |
| 8 | Schätz-Imposter | offen | Pool 150+ Schätzfragen |
| 9 | Meinungs-Imposter | offen | Skala 1–10, 100+ Fragen |
| 10 | Emoji-Erklärer mit Saboteur | offen | 150+ Begriffe |

## Abweichungen von der Anweisung
- Die Anweisung nennt eine neue Plattform mit eigenem Namen. Die Modi werden stattdessen in KittysQuiz integriert, weil dort Login, Räume und Admin schon existieren.
- Werwolf wird nicht neu gebaut, weil es ihn bereits gibt. Der bestehende Modus erfüllt die Anforderungen (Rollen, Nacht/Tag, Voting).
- Der Multi-Bot-Test mit 12 Spielern wird als Skript in `tests/` ergänzt, sobald die Modi stehen. Dafür gibt es bereits Dev-Bots in Montagsmaler als Vorlage.

## Spielerzahl
- Alle Modi müssen mit 10 bis 30 Spielern funktionieren. Abstimmungen zeigen Fortschritt („18 / 24 haben abgestimmt“) und einen Host-Button „Jetzt auswerten“.

## Datenschutzerklärung (Stand 2026-12-09, Version 1.20)
- Widerspruch aufgelöst: Die Erklärung sagt jetzt klar, dass Gäste über einen Gast-Link ohne Konto mitspielen. Für Konten gelten Anmeldung und Funktionen wie Profil, Freunde, Erfolge und Historie.
- E-Mail-Pflicht: Der Code leitet angemeldete Konten ohne Adresse auf `email_setzen.php` (auth.php, `require_email()`). Die Erklärung spricht deshalb von einer Pflicht für Konten, nicht von einer weicheren Formulierung. Gäste brauchen keine Adresse.
- Avatare: Der Text nennt jetzt alle Anbieter, die tatsächlich Bilder speichern (Discord, Google, GitHub, Steam, Twitch, Facebook, Vector).
- E-Mail-Adressen: Bestätigte Adressen übernehmen wir nur bei Discord, Google und GitHub. Steam, Twitch, Facebook und Vector werden direkt abgefragt.
- Aufsichtsbehörde: Der frühere Text nannte Baden-Württemberg. Die Stelle sitzt in Hungen (Hessen), deshalb steht jetzt der Hessische Beauftragte. Bitte bestätigen.
- Drittländer: Die Standardvertragsklauseln und das EU-US Data Privacy Framework (Angemessenheitsbeschluss vom 10. Juli 2023) werden allgemein erwähnt. Ob LiveKit und die KI-Anbieter zertifiziert sind, habe ich nicht geprüft. Der Betreiber sollte das vor Veröffentlichung nachsehen.
- DeepSeek (China): Die Übermittlung wird mit Art. 49 Abs. 1 lit. b DSGVO begründet, weil sie auf Veranlassung des Nutzers erfolgt. Das ist eine Einschätzung und ersetzt keine rechtliche Prüfung.
- Geplante Spielmodi werden als geplant gekennzeichnet und nicht beschrieben. Die Kategorien-Bombe kommt erst in die Erklärung, wenn sie live ist.

## Login-Einstieg (Stand 2026-12-10)

- Gast-Anmeldung auf der Startseite (`gast_login.php`): nur ein Name, kein Eintrag in der Datenbank. Der Hinweis „Deine Daten werden nicht gespeichert“ steht auf der Seite. Der Gast lebt nur in der Sitzung.
- Raumcode auf der Startseite (`raum_code.php`): Angemeldete gehen direkt in den Raum, alle anderen werden erst nach einem Gast-Namen in den Raum geleitet. Die Raumcodes sind kurz, deshalb begrenzt eine Rate-Grenze die Versuche pro IP auf 30 je 15 Minuten.
- Magic Link (`magic_link.php`, `magic_link_einloggen.php`): nur für lokale Konten, genau wie der Passwort-Reset. Der Link ist 15 Minuten gültig und wird beim Einlösen sofort gelöscht. Konten mit 2FA bleiben außen vor, damit der zweite Faktor nicht umgangen wird. Die Antwort auf die Anfrage ist immer gleich, damit niemand herausfinden kann, wer ein Konto hat.
- OAuth-Knöpfe im 2er-Raster. Das Badge „Zuletzt genutzt“ merkt sich nur der Browser (localStorage). Es gibt keinen Serverdatensatz dafür.
- QR-Code-Login: nicht umgesetzt. Stand: Stub, es gibt keinen QR-Code auf der Seite. Der Grund: Ein QR-Code mit dem Raumcode müsste über einen Drittanbieter-Dienst erzeugt werden, dadurch gelangt der Raumcode zu diesem Dienst. Eine eigene Erzeugung braucht eine Bibliothek. Entscheidung offen.
- Passkey / WebAuthn: nicht umgesetzt. Es braucht eine Bibliothek und damit Composer auf dem Server, das ist auf dem Server bisher nicht vorgesehen. Entscheidung offen.
- Datenschutz: Die Datenschutzerklärung nennt die Anmeldewege noch nicht vollständig. Der Magic Link versendet nur Mails an die hinterlegte Adresse, wie der Passwort-Reset. Eine Anpassung von `datenschutz.php` ist nötig, bevor der Link öffentlich beworben wird.
