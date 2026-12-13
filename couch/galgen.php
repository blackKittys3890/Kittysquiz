<?php
// Version 1.1
// Galgenmännchen (2 bis 4 Personen am selben Gerät): Eine Person tippt ein Wort ein (verdeckt), die anderen raten gemeinsam. 6 Fehler sind erlaubt.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(2, 4);
couch_kopf('Galgenmännchen', '
.wort{font-size:30px;letter-spacing:6px;font-weight:800;margin:14px 0}
.buchstaben{display:grid;grid-template-columns:repeat(9,1fr);gap:4px;margin-top:10px}
.buchstaben button{padding:8px 0;font-size:15px;min-width:0}
.buchstaben button.falsch{background:#c94b4b;color:#fff}.buchstaben button.richtig{background:#2fb344;color:#fff}
.fehler{font-size:18px;margin-top:6px}
.sichtschutz{font-size:20px;margin:30px 0;line-height:1.6}
input[type=password]{font-size:20px;padding:10px;border-radius:12px;border:2px solid #ffd23f;background:#14101f;color:#fff;text-align:center;text-transform:uppercase}
');
?>
<div class="info" id="info"></div>
<div id="bereich"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    var MAX = 6;
    var ZEICHEN = 'ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÜ'.split('');
    var wort, geraten, fehler, bereich = document.getElementById('bereich'), info = document.getElementById('info');

    function neu() {
        var rater = 1, geber = 0;
        sichtschutzGeber();
    }

    // Die Person, die das Wort eingibt, sieht den Bildschirm allein. Die anderen dürfen nicht hinschauen.
    function sichtschutzGeber() {
        bereich.innerHTML = '<div class="sichtschutz">Die Person, die das Wort ausdenkt, bekommt das Gerät.<br>'
            + '<button type="button" id="los">Ich denke mir ein Wort aus</button></div>';
        info.textContent = '';
        document.getElementById('los').addEventListener('click', wortEingeben);
    }

    function wortEingeben() {
        bereich.innerHTML = '<p>Wort eingeben (mindestens 4 Buchstaben, verdeckt):</p>'
            + '<input type="password" id="wort" maxlength="20" autocomplete="off"> '
            + '<p><button type="button" id="ok">Weiter</button></p>';
        document.getElementById('ok').addEventListener('click', function () {
            var t = document.getElementById('wort').value.trim().toUpperCase();
            if (!/^[A-ZÄÖÜ]{4,}$/.test(t)) { info.textContent = 'Nur Buchstaben, mindestens 4.'; return; }
            wort = t; geraten = []; fehler = 0;
            spielen();
        });
    }

    function anzeige() {
        return wort.split('').map(function (ch) { return geraten.indexOf(ch) >= 0 ? ch : '_'; }).join(' ');
    }

    function spielen() {
        var verloren = fehler >= MAX;
        var gewonnen = wort.split('').every(function (ch) { return geraten.indexOf(ch) >= 0; });
        var knoepfe = ZEICHEN.map(function (ch) {
            var nr = geraten.indexOf(ch);
            var klasse = nr < 0 ? '' : (wort.indexOf(ch) >= 0 ? 'richtig' : 'falsch');
            var dis = (nr >= 0 || verloren || gewonnen) ? 'disabled' : '';
            return '<button type="button" class="' + klasse + '" data-ch="' + ch + '" ' + dis + '>' + ch + '</button>';
        }).join('');
        bereich.innerHTML = '<div class="wort">' + anzeige() + '</div>'
            + '<div class="fehler">Fehler: ' + fehler + ' von ' + MAX + '</div>'
            + '<div class="buchstaben">' + knoepfe + '</div>'
            + (verloren || gewonnen ? '<p><button type="button" id="neu">Neues Spiel</button></p>' : '');
        if (verloren) info.textContent = 'Verloren! Das Wort war ' + wort + '.';
        else if (gewonnen) { info.textContent = 'Gewonnen! ' + namen.join(', ') + ' haben es zusammen geschafft.'; couchErfolg('galgen_sieg'); }
        else info.textContent = 'Alle zusammen raten.';
        bereich.querySelectorAll('.buchstaben button').forEach(function (b) {
            b.addEventListener('click', function () { tippe(b.dataset.ch); });
        });
        var n = document.getElementById('neu');
        if (n) n.addEventListener('click', sichtschutzGeber);
    }

    function tippe(ch) {
        geraten.push(ch);
        if (wort.indexOf(ch) < 0) fehler++;
        spielen();
    }

    neu();
})();
</script>
<?php couch_fuss(); ?>
