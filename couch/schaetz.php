<?php
// Version 1.0
// Schätz-Wettlauf (1 bis 4 Personen am selben Gerät): Jede Runde gibt es eine Schätzfrage. Wer am nächsten dran ist, bekommt den Punkt.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(1, 4);
couch_kopf('Schätz-Wettlauf', '
.frage{font-size:19px;margin:10px 0;line-height:1.5}
.sichtschutz{font-size:20px;margin:24px 0;line-height:1.6}
input[type=number]{width:60%;font-size:22px;padding:10px;border-radius:12px;border:2px solid #ffd23f;background:#14101f;color:#fff;text-align:center}
');
?>
<div class="info" id="info"></div>
<div id="bereich"></div>
<div id="stand"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    // [Frage, richtige Zahl]
    var FRAGEN = [
        ['Wie hoch ist der Mount Everest in Metern?', 8849],
        ['Wie viele Bundesländer hat Deutschland?', 16],
        ['Wie viele Knochen hat ein erwachsener Mensch?', 206],
        ['Wie viele Zähne hat ein erwachsener Mensch?', 32],
        ['Wie viele Spieler stehen auf einem Fußballfeld pro Team?', 11],
        ['Wie viele Tage hat ein Schaltjahr?', 366],
        ['Wie viele Minuten hat ein Tag?', 1440],
        ['Wie lang ist der Rhein ungefähr in Kilometern?', 1233],
        ['Wie lang ist die Donau ungefähr in Kilometern?', 2850],
        ['Wie viele Kilometer pro Sekunde ist das Licht schnell (gerundet)?', 300000],
        ['Wie viele Einwohner hat Berlin ungefähr in Millionen?', 3],
        ['Wie viele Kontinente gibt es?', 7],
        ['Wie viele Seiten hat ein Würfel?', 6],
        ['Wie viele Ecken hat ein Würfel?', 8],
        ['Wie viele Herzschläge macht ein Mensch in einer Minute ungefähr?', 70]
    ];
    var RUNDEN = 5;
    var punkte, runde, reihe, frage, eingaben, bereich = document.getElementById('bereich'), info = document.getElementById('info'), stand = document.getElementById('stand');

    function neu() {
        punkte = namen.map(function () { return 0; });
        runde = 0;
        naechsteRunde();
    }

    function naechsteRunde() {
        if (runde >= RUNDEN) return ende();
        frage = FRAGEN[Math.floor(Math.random() * FRAGEN.length)];
        reihe = 0; eingaben = [];
        schaetzen();
    }

    function schaetzen() {
        bereich.innerHTML = '<p class="frage">' + frage[0] + '</p>'
            + '<p><strong>' + namen[reihe] + '</strong>, schätze: <input type="number" id="zahl" step="any"></p>'
            + '<p><button type="button" id="ok">Abgeben</button></p>';
        info.textContent = 'Runde ' + (runde + 1) + ' von ' + RUNDEN;
        zeigeStand();
        var feld = document.getElementById('zahl');
        feld.focus();
        document.getElementById('ok').addEventListener('click', function () {
            if (feld.value === '') return;
            eingaben.push(parseFloat(feld.value));
            reihe++;
            if (reihe < namen.length) {
                bereich.innerHTML = '<div class="sichtschutz">Gerät an die nächste Person weitergeben.<br><button type="button" id="los">Weiter</button></div>';
                document.getElementById('los').addEventListener('click', schaetzen);
            } else {
                aufloesen();
            }
        });
    }

    function aufloesen() {
        var abstaende = eingaben.map(function (z) { return Math.abs(z - frage[1]); });
        var kleinster = Math.min.apply(null, abstaende);
        var gewinner = [];
        abstaende.forEach(function (a, i) { if (a === kleinster) { gewinner.push(i); punkte[i]++; } });
        var zeilen = namen.map(function (n, i) { return n + ': ' + eingaben[i]; }).join('<br>');
        bereich.innerHTML = '<p class="frage">' + frage[0] + '</p><p>Richtig ist: <strong>' + frage[1] + '</strong></p><p>' + zeilen + '</p>'
            + '<p>Punkt für ' + gewinner.map(function (i) { return namen[i]; }).join(', ') + '</p>'
            + '<p><button type="button" id="weiter">Weiter</button></p>';
        document.getElementById('weiter').addEventListener('click', function () { runde++; naechsteRunde(); });
        zeigeStand();
    }

    function ende() {
        var besten = Math.max.apply(null, punkte);
        var sieger = namen.filter(function (n, i) { return punkte[i] === besten; });
        bereich.innerHTML = '<p>Ende!</p><button type="button" id="neu2">Neues Spiel</button>';
        info.textContent = 'Gewinner: ' + sieger.join(', ');
        zeigeStand();
        document.getElementById('neu2').addEventListener('click', neu);
    }

    function zeigeStand() {
        stand.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>');
    }

    neu();
})();
</script>
<?php couch_fuss(); ?>
