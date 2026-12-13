<?php
// Version 1.0
// Zielwurf (1 bis 4 Personen am selben Gerät): Jede Person wirft 3 Mal. Ein Wurf bringt 0 bis 10 Punkte. Wer am Ende die meisten Punkte hat, gewinnt.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(1, 4);
couch_kopf('Zielwurf', '
.wurf{font-size:54px;font-weight:900;color:#ffd23f;margin:14px 0}
.sichtschutz{font-size:20px;margin:30px 0;line-height:1.6}
');
?>
<div class="info" id="info"></div>
<div id="bereich"></div>
<div id="stand"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    var WUERFE = 3;
    var punkte, am, wurfNr, bereich = document.getElementById('bereich'), info = document.getElementById('info'), stand = document.getElementById('stand');

    function neu() {
        punkte = namen.map(function () { return 0; });
        am = 0; wurfNr = 0;
        sichtschutz();
    }

    function zeigeStand() {
        stand.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>');
    }

    function sichtschutz() {
        bereich.innerHTML = '<div class="sichtschutz">Gerät an <strong>' + namen[am] + '</strong>.<br>'
            + '<button type="button" id="los">Ich bin ' + namen[am] + ' – los!</button></div>';
        info.textContent = '';
        zeigeStand();
        document.getElementById('los').addEventListener('click', werfen);
    }

    function werfen() {
        bereich.innerHTML = '<div class="wurf" id="zahl">–</div><button type="button" id="wurf">Werfen!</button>';
        document.getElementById('wurf').addEventListener('click', function () {
            var wurf = Math.floor(Math.random() * 11);
            punkte[am] += wurf;
            document.getElementById('zahl').textContent = wurf;
            wurfNr++;
            this.disabled = true;
            setTimeout(naechster, 1000);
        });
        info.textContent = namen[am] + ', Wurf ' + (wurfNr + 1) + ' von ' + WUERFE + '.';
    }

    function naechster() {
        if (wurfNr < WUERFE) { werfen(); return; }
        wurfNr = 0;
        am++;
        if (am < namen.length) { sichtschutz(); return; }
        ende();
    }

    function ende() {
        var besten = Math.max.apply(null, punkte);
        var sieger = namen.filter(function (n, i) { return punkte[i] === besten; });
        bereich.innerHTML = '<p>Ende!</p><button type="button" id="neu2">Neues Spiel</button>';
        info.textContent = 'Gewinner: ' + sieger.join(', ') + ' (' + besten + ' Punkte)';
        zeigeStand();
        document.getElementById('neu2').addEventListener('click', neu);
    }

    neu();
})();
</script>
<?php couch_fuss(); ?>
