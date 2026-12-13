<?php
// Version 1.0
// Stille Post (2 bis 4 Personen am selben Gerät): Jede Person sieht nur den Satz der vorherigen und schreibt ihn neu. Am Ende sieht man, was aus dem Satz geworden ist.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(2, 4);
couch_kopf('Stille Post', '
.sichtschutz{font-size:20px;margin:30px 0;line-height:1.6}
.satz{font-size:20px;background:rgba(255,255,255,.1);border-radius:14px;padding:14px;margin:12px 0;text-align:left}
input[type=text]{width:90%;font-size:18px;padding:10px;border-radius:12px;border:2px solid #ffd23f;background:#14101f;color:#fff}
');
?>
<div class="info" id="info"></div>
<div id="bereich"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    var verlauf, schritt;
    var bereich = document.getElementById('bereich'), info = document.getElementById('info');

    function neu() {
        verlauf = []; schritt = 0;
        sichtschutz();
    }

    // Das Gerät wird weitergegeben, bevor die nächste Person schreibt
    function sichtschutz() {
        bereich.innerHTML = '<div class="sichtschutz">Gerät an <strong>' + namen[schritt] + '</strong> weitergeben.<br>'
            + '<button type="button" id="los">Ich bin ' + namen[schritt] + ' – los!</button></div>';
        info.textContent = '';
        document.getElementById('los').addEventListener('click', schreiben);
    }

    function schreiben() {
        var vorher = schritt === 0 ? null : verlauf[verlauf.length - 1];
        var kopf = vorher === null
            ? 'Schreib einen Satz, der alle überrascht:'
            : 'Dein Satz (nur für dich): <div class="satz">' + escapeHtml(vorher) + '</div>Schreibe ihn neu:';
        bereich.innerHTML = '<p>' + kopf + '</p><input type="text" id="satz" maxlength="140" autocomplete="off">'
            + '<p><button type="button" id="ok">Weiter</button></p>';
        var feld = document.getElementById('satz');
        feld.focus();
        document.getElementById('ok').addEventListener('click', function () {
            var t = feld.value.trim();
            if (t === '') return;
            verlauf.push(t);
            schritt++;
            if (schritt < namen.length) sichtschutz();
            else ende();
        });
    }

    function ende() {
        var zeilen = verlauf.map(function (t, i) { return '<div class="satz">' + (i + 1) + '. ' + escapeHtml(namen[i]) + ': ' + escapeHtml(t) + '</div>'; }).join('');
        bereich.innerHTML = '<p>So hat sich der Satz verändert:</p>' + zeilen + '<p><button type="button" id="neu2">Neue Runde</button></p>';
        info.textContent = 'Ende!';
        document.getElementById('neu2').addEventListener('click', neu);
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    neu();
})();
</script>
<?php couch_fuss(); ?>
