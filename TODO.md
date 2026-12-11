# TODO – Neue Spielmodi

- [ ] 6. Wer würde eher…? (`modes/wuerde_eher/`)
  - [x] Schema, Fragenpool, Phasen (Frage, Abstimmung, Auswertung)
  - [x] Seite mit Host-Steuerung und Abstimmungsfortschritt
  - [x] Verdrahtung in Modus-Liste, Lobby, Admin, Weiterleitungen
  - [ ] Test mit Bots (Dev-Modus), noch nicht im Browser geprüft
- [x] 3. 2 Wahrheiten, 1 Lüge (`modes/zwei_wahrheiten/`): Eingabe, Vorstellen, Abstimmung, Auflösung, Punkte (Browser-Test offen)
- [x] 4. Kategorien-Bombe (`modes/kategorien_bombe/`): Timer, Weitergabe, Explosion, Minuspunkte, Ton und Vibration (Browser-Test offen)
- [x] 1. Imposter-Wortspiel (`modes/imposter/`): 250 Wörter in 10 Kategorien, Rollen, Sprecher, Abstimmung, Tipp mit Toleranz (Browser-Test offen)
- [x] 7. Stadt, Land, Lüge (`modes/stadt_land_luege/`): Buchstabe, 5 Kategorien aus 56, Imposter schummelt in 2 markierten, 15-Sek.-Countdown, Abstimmung (Browser-Test offen)
- [x] 8. Schätz-Imposter (`modes/schaetz_imposter/`) (55 gesicherte Schätzfragen, Ziel 150+ offen; Browser-Test offen)
- [x] 9. Meinungs-Imposter (`modes/meinungs_imposter/`) (102 Fragen; Browser-Test offen)
- [x] 10. Emoji-Erklärer mit Saboteur (`modes/emoji_erklaerer/`) (157 Begriffe; Browser-Test offen)
- [~] 5. Stille Post Extrem (`modes/stille_post/`, Canvas mit 4 Sub-Modi) (alle drei Modi gebaut; Daumenkino und Unsichtbare Tinte als Modus-Wahl ergänzt; Browser-Test offen)
- [x] Werwolf: bereits vorhanden, nicht neu gebaut (siehe DECISIONS.md)
- [x] Mehrspieler-Test mit 12 Bots über alle Modi (tests/multi_player_test.php; Testspieler statt Bots, da Bots in den neuen Modi ausgeschlossen sind)
- [~] Bots in den neuen Modi: spielen automatisch mit (Schätz, Meinungs, Emoji, Speed-Kopie, Stille Post, Stadt Land Lüge); Browser- und DB-Test offen
- [x] README: Spielregeln und Starten ergänzen (Logik-Test tests/modes_pure_test.php und tests/multi_player_test.php; Browser-Test offen)

## Login- & Einstiegs-Anweisung (begonnen, siehe Markierungen)
- [x] Gast-Login ohne Account mit Hinweis „Deine Daten werden nicht gespeichert“, optional später verknüpfbar (Startseite, gast_login.php; Datenschutz-Anpassung offen)
- [x] Raumcode-Direkteinstieg auf der Login-Seite (raum_code.php)
- [~] QR-Code-Login (Stub-Anteile in DECISIONS.md dokumentieren) (nur Stub, siehe DECISIONS.md)
- [~] Passkey / WebAuthn (nicht umgesetzt, Entscheidung offen, siehe DECISIONS.md)
- [x] Magic Link per E-Mail (Einmal-Nutzung, Ablaufzeit) (magic_link.php, nur lokale Konten, 2FA ausgeschlossen)
- [x] OAuth-Buttons im 2er-Grid, „Zuletzt genutzt“-Badge (2er-Raster, Badge per localStorage)

## Datenschutz
- [x] Datenschutzerklärung überarbeitet (Version 1.20, Stand 9.12.2026 23:21): Widersprüche, Drittländer, Modi, Avatare, Aufsichtsbehörde

## Ideen (Stand 2026-12-11)
- [ ] Discord-Ping, wenn Freunde einen offenen Raum erstellen (Webhook in config.php, kein Zugriff auf den uno-Bot; Ziel: Nachricht in einen Kanal, nicht per Direktnachricht)

## Codenames (neuer Modus, noch nicht gebaut)
- [ ] Kein echter Host, alle spielen mit. Jeder wählt selbst sein Team (rot oder blau).
- [ ] Spielfeld 5x5 mit Wörtern, je ein Spionage-Meister pro Team gibt Hinweis und Zahl.
- [ ] Wörter im Kategorien- und Fragen-Editor für neue Modi einbaubar (inkl. Bildauswahl wie bei den Kacheln).
- [x] Kachelbild liegt unter assets/modes/codenames.jpg (aus Gemini)

## Bot und Webseite (Idee)
- [ ] Kommunikation zwischen Discord-Bot und Webseite: Optionen: (a) Webseite schreibt Ereignisse in eine Tabelle, der Bot fragt sie regelmäßig ab; (b) Webseite schickt signierte Anfragen an einen kleinen Endpunkt im Bot; (c) nur Webhook in einen Kanal (Vorschlag für den Discord-Ping)
- [x] Codenames: Spiellogik, Schnittstelle (cn_api.php) und Spielseite (codenames.php) gebaut, noch nicht im Browser getestet
- [ ] Codenames: Verdrahtung in Modus-Auswahl, Lobby, Admin und Weiterleitungen
- [ ] Codenames: Wörter im Fragen-Editor, Wortliste auf rund 400 erweitern
- [ ] Codenames: Spieler, die den Raum verlassen, aus der Teamliste entfernen
