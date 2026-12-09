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
