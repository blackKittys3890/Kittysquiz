# KittysQuiz

Webseite mit Spielmodi für Gruppen: Quiz, Rätsel, Zeichenspiele und Imposter-Varianten. Gebaut mit PHP 8, PDO/MySQL und JavaScript ohne Framework. Oberflächen auf Deutsch und Englisch.

## Spielmodi

| Modus | Kurz erklärt |
|---|---|
| Montagsmaler | Ein Spieler zeichnet, die anderen raten. |
| Wer würde eher…? | Alle stimmen ab, wer in einer Situation am ehesten etwas tut. |
| 2 Wahrheiten, 1 Lüge | Eine Person erzählt drei Aussagen, die anderen finden die Lüge. |
| Kategorien-Bombe | Eine Bombe wandert durch die Runde, wer sie nicht entschärft, verliert einen Punkt. |
| Imposter-Wortspiel | Alle außer dem Imposter kennen ein Wort, der Imposter muss es aus den Hinweisen erraten. |
| Stadt, Land, Lüge | Buchstabe und Kategorien, zwei Imposter schummeln in markierten Kategorien. |
| Schätz-Imposter | Alle schätzen eine Zahl, die Crew kennt die richtige Antwort, der Imposter nicht. |
| Meinungs-Imposter | Alle bewerten auf einer Skala von 1 bis 10, die Crew kennt die Haltung der Gruppe. |
| Emoji-Erklärer mit Saboteur | Ein Erklärer beschreibt einen Begriff mit Emojis, Saboteure kennen ihn nicht. |
| Stille Post Extrem | Ketten aus Wort, Zeichnung und Beschreibung in den Modi Klassisch, Daumenkino und Unsichtbare Tinte. |
| Speed-Kopie | Alle kopieren ein Motiv in 30 Sekunden, danach stimmen alle für die beste Kopie ab. |

Die Modi „Schätz-Imposter“, „Meinungs-Imposter“, „Emoji-Erklärer“, „Stadt, Land, Lüge“, „Stille Post“ und „Speed-Kopie“ haben eigene Tabellen mit dem Präfix `kr_<kürzel>_`. Sie legen ihre Tabellen beim ersten Aufruf selbst an.

## Aufbau

- `modes/<modus>/`: je Modus eine Bibliothek (`*_lib.php`, Tabellen und Spiellogik), eine API (`*_api.php`, JSON, Schreibaktionen per POST) und die Seite mit dem Raum.
- Modus-Listen: Neue Modi werden in `modes/host_settings_lib.php` (`hs_mode_urls`, `hs_mode_labels`), `modus_auswahl.php`, `lobby.php`, `admin/admin_modes.php`, `profile/freunde.php`, `gast.php` und in den Seiten-Karten der Modi eingetragen. Die Freigabe steuert `kr_modes` über `mode_enabled` und `mode_selectable` in `auth.php`.
- Texte: `lang/de.php` und `lang/en.php`. In JavaScript über `t_gruppe('präfix.')`.
- Zeitangaben für Timer kommen vom Server (`now_ms`), der Client gleicht den Versatz aus.

## Lokal starten

1. Webserver mit PHP 8 und MySQL/MariaDB bereitstellen, zum Beispiel Laragon unter Windows.
2. `config.php` im Projektordner anlegen. Die Datei enthält Zugangsdaten und liegt nicht im Repository. Ihre Inhalte pflegt der Betreiber von Hand auf dem Server.
3. Die Seite im Browser öffnen. Die Tabellen der Modi entstehen beim ersten Besuch.

## Veröffentlichung

Jeder Push auf `main` wird automatisch auf den Server übertragen. Geheimnisse wie Client-Secrets, App-Schlüssel oder API-Keys gehören nicht ins Repository und nicht in Chats. Sie stehen nur in `config.php` auf dem Server.

## Tests

- `php tests/modes_pure_test.php`: prüft die reine Logik der neuen Modi ohne Datenbank, zum Beispiel Schrittfolgen, Fragenpools und die Tippfehler-Toleranz. Außerdem prüft er, dass jede Modus-Datei mit `<?php` beginnt.
- `KS_TEST_DB=1 php tests/multi_player_test.php`: spielt mit zwölf Testspielern je eine Runde der Modi Schätz-Imposter, Meinungs-Imposter, Emoji-Erklärer, Stille Post und Speed-Kopie durch. Nur auf einer Testdatenbank ausführen, der Test schreibt Zeilen und räumt sie wieder auf.

Die Testspieler haben keinen Präfix `bot_`. Die neuen Modi schließen Bots aus den Teilnehmern aus, weil sonst Bots mitspielen würden, die nicht antworten.

## Datenschutz

Die Datenschutzerklärung liegt in `datenschutz.php`. Änderungen daran brauchen einen Eintrag „Letztes Update“ mit Datum und Uhrzeit in Europe/Berlin.

## Mitarbeit

Entscheidungen zur Architektur stehen in `DECISIONS.md`, offene Punkte in `TODO.md`.
