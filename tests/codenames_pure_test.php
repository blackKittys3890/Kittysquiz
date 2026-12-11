<?php
// Version 1.0 – Reine Tests für Codenames (ohne Datenbank)
require_once __DIR__ . '/../modes/codenames/cn_lib.php';

$ok = 0; $fail = 0;
function pruefe(bool $bed, string $name): void {
    global $ok, $fail;
    if ($bed) $ok++; else { $fail++; echo "FEHLER: $name\n"; }
}

// Spielfeld: 25 Karten, Verteilung 9/8/7/1
foreach (['rot', 'blau'] as $start) {
    for ($lauf = 0; $lauf < 20; $lauf++) {
        $feld = cn_spielfeld(cn_woerter(), $start);
        pruefe(count($feld) === 25, "25 Karten ($start)");
        $z = array_count_values(array_column($feld, 'farbe'));
        pruefe(($z[$start] ?? 0) === 9, "9 Karten für Startteam $start");
        $andere = $start === 'rot' ? 'blau' : 'rot';
        pruefe(($z[$andere] ?? 0) === 8, "8 Karten für das andere Team");
        pruefe(($z['neutral'] ?? 0) === 7 && ($z['attentat'] ?? 0) === 1, "7 neutral, 1 Attentäter");
        $woerter = array_column($feld, 'wort');
        pruefe(count(array_unique($woerter)) === 25, "keine doppelten Wörter");
    }
}
try { cn_spielfeld(['a', 'b'], 'rot'); pruefe(false, 'zu wenige Wörter wirft Fehler'); }
catch (RuntimeException $e) { pruefe(true, 'zu wenige Wörter wirft Fehler'); }

// Hinweise
$feld = [['wort' => 'Apfel', 'farbe' => 'rot']];
pruefe(cn_hinweis_gueltig('Frucht', 2, $feld), 'gültiger Hinweis');
pruefe(!cn_hinweis_gueltig('Apfel', 1, $feld), 'Feldwort als Hinweis abgelehnt');
pruefe(!cn_hinweis_gueltig('apfel', 1, $feld), 'Feldwort ohne Groß/Klein abgelehnt');
pruefe(!cn_hinweis_gueltig('zwei Worte', 1, $feld), 'Leerzeichen abgelehnt');
pruefe(!cn_hinweis_gueltig('Obst', 10, $feld), 'Zahl über 9 abgelehnt');
pruefe(!cn_hinweis_gueltig('Obst', -1, $feld), 'negative Zahl abgelehnt');
pruefe(!cn_hinweis_gueltig('  ', 1, $feld), 'leerer Hinweis abgelehnt');

// Gewinner
$f = [
    ['farbe' => 'rot', 'aufgedeckt' => true], ['farbe' => 'rot', 'aufgedeckt' => true],
    ['farbe' => 'blau', 'aufgedeckt' => false], ['farbe' => 'attentat', 'aufgedeckt' => false],
];
pruefe(cn_gewinner($f, 'rot', 'rot') === 'rot', 'rot hat alle eigenen Karten');
pruefe(cn_gewinner($f, 'blau', 'attentat') === 'rot', 'Attentäter von blau gibt Sieg an rot');
pruefe(cn_gewinner($f, 'rot', 'attentat') === 'blau', 'Attentäter von rot gibt Sieg an blau');
$offen = [['farbe' => 'rot', 'aufgedeckt' => false], ['farbe' => 'blau', 'aufgedeckt' => false]];
pruefe(cn_gewinner($offen, 'rot', 'neutral') === null, 'noch offen gibt null');

echo "$ok von " . ($ok + $fail) . " Prüfungen bestanden\n";
exit($fail ? 1 : 0);
