<?php
// Version 1.0
// Plus-Minus-Duell (2 Personen am selben Gerät): 10 Rechenaufgaben, reihum. Wer richtig rechnet, bekommt den Punkt. Nach 8 Sekunden gibt es keinen Punkt.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(2, 2);
couch_kopf('Plus-Minus-Duell', '
.aufgabe{font-size:40px;font-weight:800;margin:14px 0}
.zeit{font-size:20px;color:#ffd23f}
input[type=number]{width:50%;font-size:26px;padding:10px;border-radius:12px;border:2px solid #ffd23f;background:#14101f;color:#fff;text-align:center}
.sichtschutz{font-size:20px;margin:30px 0;line-height:1.6}
');
?>
<div class="info" id="info"></div>
<div id="bereich"></div>
<div id="stand"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    var AUFGABEN_ZAHL = 10, ZEIT = 8;
    var punkte, nr, am, aufgabe, timer, rest, bereich = document.getElementById('bereich'), info = document.getElementById('info'), stand = document.getElementById('stand');

    function neu() {
        punkte = [0, 0]; nr = 0; am = 0;
        naechste();
    }

    function aufgabeErzeugen() {
        var a = Math.floor(Math.random() * 90) + 10, b = Math.floor(Math.random() * 90) + 10;
        if (Math.random() < 0.5) return { text: a + ' + ' + b, ergebnis: a + b };
        if (a < b) { var t = a; a = b; b = t; }
        return { text: a + ' − ' + b, ergebnis: a - b };
    }

    function naechste() {
        if (nr >= AUFGABEN_ZAHL) return ende();
        am = nr % 2;
        bereich.innerHTML = '<div class="sichtschutz">Gerät an <strong>' + namen[am] + '</strong>.<br>'
            + '<button type="button" id="los">Ich bin ' + namen[am] + ' – los!</button></div>';
        info.textContent = 'Aufgabe ' + (nr + 1) + ' von ' + AUFGABEN_ZAHL;
        stand.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>');
        document.getElementById('los').addEventListener('click', frage);
    }

    function frage() {
        aufgabe = aufgabeErzeugen();
        rest = ZEIT;
        bereich.innerHTML = '<div class="aufgabe">' + aufgabe.text + ' = ?</div>'
            + '<div class="zeit" id="zeit">' + rest + ' s</div>'
            + '<input type="number" id="antwort"> <p><button type="button" id="ok">Abgeben</button></p>';
        var feld = document.getElementById('antwort');
        feld.focus();
        timer = setInterval(function () {
            rest--;
            document.getElementById('zeit').textContent = rest + ' s';
            if (rest <= 0) { clearInterval(timer); auswerten(null); }
        }, 1000);
        document.getElementById('ok').addEventListener('click', function () {
            if (feld.value === '') return;
            clearInterval(timer);
            auswerten(parseInt(feld.value, 10));
        });
    }

    function auswerten(zahl) {
        var richtig = zahl === aufgabe.ergebnis;
        if (richtig) punkte[am]++;
        bereich.innerHTML = '<div class="aufgabe">' + aufgabe.text + ' = ' + aufgabe.ergebnis + '</div>'
            + '<p>' + (richtig ? 'Richtig!' : (zahl === null ? 'Zeit ist um.' : 'Falsch.')) + '</p>'
            + '<p><button type="button" id="weiter">Weiter</button></p>';
        document.getElementById('weiter').addEventListener('click', function () { nr++; naechste(); });
    }

    function ende() {
        var besten = Math.max.apply(null, punkte);
        var sieger = namen.filter(function (n, i) { return punkte[i] === besten; });
        bereich.innerHTML = '<p>Ende!</p><button type="button" id="neu2">Neues Spiel</button>';
        info.textContent = besten === punkte[0] && punkte[0] === punkte[1] ? 'Unentschieden!' : 'Gewinner: ' + sieger.join(', ');
        stand.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>');
        document.getElementById('neu2').addEventListener('click', neu);
    }

    neu();
})();
</script>
<?php couch_fuss(); ?>
