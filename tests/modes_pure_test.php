<?php
// Version 1.1
// Prüft die reine Logik der neuen Modi ohne Datenbank. Aufruf: php tests/modes_pure_test.php
declare(strict_types=1);

require_once dirname(__DIR__) . '/modes/emoji_erklaerer/emo_lib.php';
require_once dirname(__DIR__) . '/modes/stille_post/sp_lib.php';
require_once dirname(__DIR__) . '/modes/speed_kopie/sk_lib.php';
require_once dirname(__DIR__) . '/modes/schaetz_imposter/sch_lib.php';
require_once dirname(__DIR__) . '/modes/meinungs_imposter/mei_lib.php';
require_once dirname(__DIR__) . '/modes/stadt_land_luege/slg_lib.php';

$fehler = 0;
$tests = 0;
function pruefe(string $name, bool $ok): void {
    global $fehler, $tests;
    $tests++;
    if (!$ok) { $fehler++; echo "FEHLER: $name\n"; }
}

// Emoji-Erklärer: Vergleich und Eingabeprüfung
pruefe('Umlaute werden aufgelöst', emo_norm('Größe') === 'groesse');
pruefe('Exakter Treffer', emo_richtig('Pinguin', 'Pinguin'));
pruefe('Tippfehler wird toleriert', emo_richtig('Pingiun', 'Pinguin'));
pruefe('Groß und klein egal', emo_richtig('eisbär', 'Eisbär'));
pruefe('Falscher Begriff', !emo_richtig('Katze', 'Hund'));
pruefe('Leerer Tipp ist falsch', !emo_richtig('', 'Hund'));
pruefe('Zwei Emojis gültig', emo_emojis_pruefen('🐱 🌧️') !== null);
pruefe('Buchstaben abgelehnt', emo_emojis_pruefen('cat') === null);
pruefe('Vier Emojis abgelehnt', emo_emojis_pruefen('🐱 🐱 🐱 🐱') === null);
pruefe('Ziffer abgelehnt', emo_emojis_pruefen('🐱 1') === null);
pruefe('Begriffsliste ohne Doppelte', count(array_unique(emo_begriffe())) === count(emo_begriffe()));

// Stille Post: Schrittfolge je Modus
$klassisch = array_map(fn($s) => sp_typ($s, 'klassisch'), range(0, 4));
pruefe('Klassisch: wort, bild, text, bild, text', $klassisch === ['wort', 'bild', 'text', 'bild', 'text']);
$daumen = array_map(fn($s) => sp_typ($s, 'daumenkino'), range(0, 8));
pruefe('Daumenkino: Wort, dann drei Bilder, dann Text',
    $daumen === ['wort', 'bild', 'bild', 'bild', 'text', 'bild', 'bild', 'bild', 'text']);
pruefe('Daumenkino: Bildnummern 0, 1, 2', [sp_frame(1, 'daumenkino'), sp_frame(2, 'daumenkino'), sp_frame(3, 'daumenkino')] === [0, 1, 2]);
pruefe('Daumenkino: Beschreibung hat keine Bildnummer', sp_frame(4, 'daumenkino') === null);
pruefe('Klassisch: keine Bildnummern', sp_frame(1, 'klassisch') === null);
pruefe('Wortliste ohne Doppelte', count(array_unique(sp_woerter())) === count(sp_woerter()));

// Speed-Kopie: anonyme Kennzeichen
$t1 = sk_token(5, 1, 'test_01');
pruefe('Kennzeichen ist stabil', $t1 === sk_token(5, 1, 'test_01'));
pruefe('Kennzeichen wechselt je Runde', $t1 !== sk_token(5, 2, 'test_01'));
pruefe('Kennzeichen wechselt je Spieler', $t1 !== sk_token(5, 1, 'test_02'));
pruefe('Kennzeichen hat zwölf Zeichen', strlen($t1) === 12);

// Schätz-Imposter: Fragen vollständig und eindeutig
$sch = sch_fragen();
pruefe('Schätzfragen: mindestens 40', count($sch) >= 40);
pruefe('Schätzfragen: Frage, Lösung, Einheit vorhanden',
    array_reduce($sch, fn($ok, $f) => $ok && count($f) === 3 && is_numeric($f[1]), true));
pruefe('Schätzfragen ohne Doppelte', count(array_unique(array_column($sch, 0))) === count($sch));

// Meinungs-Imposter: Werte auf der Skala 1 bis 10
$mei = mei_fragen();
pruefe('Meinungsfragen: mindestens 30', count($mei) >= 30);
pruefe('Meinungsfragen: Werte zwischen 1 und 10',
    array_reduce($mei, fn($ok, $f) => $ok && is_int($f[2]) && $f[2] >= 1 && $f[2] <= 10, true));
pruefe('Meinungsfragen ohne Doppelte', count(array_unique(array_column($mei, 0))) === count($mei));

// Stadt, Land, Lüge: 56 Kategorien, Buchstaben ohne Q, X, Y, Z
pruefe('Kategorien: 56 Stück', count(slg_kategorien()) === 56);
pruefe('Buchstaben ohne Q, X, Y, Z', array_intersect(['Q', 'X', 'Y', 'Z'], slg_buchstaben()) === []);

// Imposter-Anzahl: einer bei kleinen Gruppen, zwei ab zehn Spielern
pruefe('Schätz-Imposter: ein Imposter bei 5 Spielern', sch_anzahl(5) === 1);
pruefe('Schätz-Imposter: zwei Imposter bei 12 Spielern', sch_anzahl(12) === 2);

// Jede PHP-Datei eines Modus muss mit dem PHP-Öffnungstag beginnen.
// php -l meldet Text ohne <?php als gültig, deshalb wird das hier gesondert geprüft.
foreach (glob(dirname(__DIR__) . '/modes/*/*.php') ?: [] as $datei) {
    $kopf = file_get_contents($datei, false, null, 0, 5);
    pruefe('Öffnungstag in ' . basename(dirname($datei)) . '/' . basename($datei), str_starts_with((string)$kopf, '<?php'));
}

echo ($tests - $fehler) . " von $tests Prüfungen bestanden\n";
exit($fehler === 0 ? 0 : 1);
