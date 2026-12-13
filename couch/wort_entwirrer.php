<?php
// Version 1.0
// Wort-Entwirrer (1 bis 4 Personen am selben Gerät): Die Buchstaben eines Wortes sind durcheinander. Wer das Wort zuerst richtig nennt, bekommt den Punkt. 5 Runden.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(1, 4);
couch_kopf('Wort-Entwirrer', '
.buchst{font-size:36px;letter-spacing:8px;font-weight:800;margin:14px 0;color:#ffd23f}
input[type=text]{width:70%;font-size:22px;padding:10px;border-radius:12px;border:2px solid #ffd23f;background:#14101f;color:#fff;text-align:center}
.sichtschutz{font-size:20px;margin:30px 0;line-height:1.6}
');
?>
<div class="info" id="info"></div>
<div id="bereich"></div>
<div id="stand"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    var WOERTER = ['HAUS','BAUM','SONNE','KATZE','BRUNNEN','MUSIK','ZAUBER','RAKETE','SCHULE','GARTEN','PIRATEN','FLUGZEUG','SCHOKOLADE','WINTER','KARTOFFEL','DRACHE','LEUCHTTURM','ABENTEUER'];
    var RUNDEN = 5;
    var punkte, runde, reihe, wort, bereich = document.getElementById('bereich'), info = document.getElementById('info'), stand = document.getElementById('stand');

    function neu() {
        punkte = namen.map(function () { return 0; });
        runde = 0;
        naechsteRunde();
    }

    function mischen(w) {
        var z = w.split('');
        do { z.sort(function () { return Math.random() - 0.5; }); } while (z.join('') === w);
        return z.join('');
    }

    function naechsteRunde() {
        if (runde >= RUNDEN) return ende();
        wort = WOERTER[Math.floor(Math.random() * WOERTER.length)];
        reihe = 0;
        zeigeSichtschutz();
    }

    function zeigeSichtschutz() {
        bereich.innerHTML = '<div class="sichtschutz">Gerät an <strong>' + namen[reihe] + '</strong>.<br>'
            + '<button type="button" id="los">Ich bin ' + namen[reihe] + ' – los!</button></div>';
        info.textContent = 'Runde ' + (runde + 1) + ' von ' + RUNDEN;
        stand.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>');
        document.getElementById('los').addEventListener('click', raten);
    }

    function raten() {
        bereich.innerHTML = '<div class="buchst">' + mischen(wort) + '</div>'
            + '<input type="text" id="antwort" autocomplete="off" autocapitalize="characters"> '
            + '<p><button type="button" id="ok">Abgeben</button></p>';
        var feld = document.getElementById('antwort');
        feld.focus();
        document.getElementById('ok').addEventListener('click', function () {
            var t = feld.value.trim().toUpperCase();
            if (t === '') return;
            if (t === wort) {
                punkte[reihe]++;
                aufloesen(namen[reihe] + ' hat es!');
            } else {
                reihe++;
                if (reihe < namen.length) {
                    aufloesen('Falsch. Die nächste Person ist dran.', true);
                } else {
                    aufloesen('Niemand hat es. Das Wort war ' + wort + '.');
                }
            }
        });
    }

    function aufloesen(text, weiterRaten) {
        bereich.innerHTML = '<p>' + text + '</p><p>Das Wort war: <strong>' + wort + '</strong></p>'
            + '<p><button type="button" id="weiter">Weiter</button></p>';
        stand.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>');
        document.getElementById('weiter').addEventListener('click', function () {
            if (weiterRaten) { zeigeSichtschutz(); return; }
            runde++;
            naechsteRunde();
        });
    }

    function ende() {
        var besten = Math.max.apply(null, punkte);
        var sieger = namen.filter(function (n, i) { return punkte[i] === besten; });
        bereich.innerHTML = '<p>Ende!</p><button type="button" id="neu2">Neues Spiel</button>';
        info.textContent = 'Gewinner: ' + sieger.join(', ');
        stand.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>');
        document.getElementById('neu2').addEventListener('click', neu);
    }

    neu();
})();
</script>
<?php couch_fuss(); ?>
