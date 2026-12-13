<?php
// Version 1.1
// Feuer-Ball (3 bis 4 Personen am selben Gerät): Der Ball brennt, die Zeit ist unbekannt. Wer ihn hat, gibt ihn weiter, bevor er explodiert. Wer explodiert, verliert ein Leben. Der letzte Übrige gewinnt.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(3, 4);
couch_kopf('Feuer-Ball', '
.ball{font-size:70px;margin:10px 0;animation:wackel .4s infinite alternate}
@keyframes wackel{from{transform:rotate(-6deg)}to{transform:rotate(6deg)}}
.leben{font-size:16px;line-height:1.8;margin-top:10px}
.tot{opacity:.35;text-decoration:line-through}
');
?>
<div class="info" id="info"></div>
<div id="bereich"></div>
<div id="leben"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    var LEBEN_START = 3;
    var leben, halter, timer = null, aktiv = false;
    var info = document.getElementById('info'), bereich = document.getElementById('bereich'), anzeige = document.getElementById('leben');

    function neu() {
        leben = namen.map(function () { return LEBEN_START; });
        halter = 0;
        aktiv = true;
        zeige();
        brenneBall();
    }

    function lebende() {
        return namen.map(function (n, i) { return i; }).filter(function (i) { return leben[i] > 0; });
    }

    function zeige() {
        anzeige.innerHTML = namen.map(function (n, i) {
            return '<span class="' + (leben[i] > 0 ? '' : 'tot') + '">' + n + ': ' + '❤'.repeat(Math.max(leben[i], 0)) + '</span>';
        }).join('<br>');
    }

    // Der Ball hat eine versteckte Zündzeit zwischen 4 und 10 Sekunden
    function brenneBall() {
        clearTimeout(timer);
        if (!aktiv) return;
        bereich.innerHTML = '<div class="ball">🔥</div>'
            + '<p><strong>' + namen[halter] + '</strong> hat den Ball.</p>'
            + '<p><button type="button" id="weiter">Weitergeben!</button></p>';
        info.textContent = 'Schnell weitergeben, bevor er explodiert!';
        document.getElementById('weiter').addEventListener('click', weitergeben);
        var zuendung = 4000 + Math.random() * 6000;
        timer = setTimeout(explodiert, zuendung);
    }

    function weitergeben() {
        if (!aktiv) return;
        clearTimeout(timer);
        var lebend = lebende();
        var pos = lebend.indexOf(halter);
        halter = lebend[(pos + 1) % lebend.length];
        brenneBall();
    }

    function explodiert() {
        if (!aktiv) return;
        leben[halter]--;
        zeige();
        var lebend = lebende();
        if (lebend.length <= 1) {
            aktiv = false;
            bereich.innerHTML = '<p>Boom!</p>';
            info.textContent = 'Gewinner: ' + namen[lebend[0]] + '!';
            couchErfolg('feuer_sieg');
            bereich.insertAdjacentHTML('beforeend', '<p><button type="button" id="neu2">Neues Spiel</button></p>');
            document.getElementById('neu2').addEventListener('click', neu);
            return;
        }
        bereich.innerHTML = '<p>💥 Boom! <strong>' + namen[halter] + '</strong> verliert ein Leben.</p>'
            + '<p><button type="button" id="los">Weiter</button></p>';
        document.getElementById('los').addEventListener('click', function () {
            if (leben[halter] <= 0) halter = lebende()[0];
            brenneBall();
        });
    }

    neu();
})();
</script>
<?php couch_fuss(); ?>
