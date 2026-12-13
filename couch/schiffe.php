<?php
// Version 1.1
// Schiffe versenken (2 Personen am selben Gerät). Jede Person hat eine zufällige Flotte. Zwischen den Zügen wird das Gerät weitergegeben.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(2, 2);
couch_kopf('Schiffe versenken', '
.raster{display:grid;grid-template-columns:repeat(10,1fr);gap:2px;max-width:360px;margin:8px auto}
.zelle{aspect-ratio:1;border:0;border-radius:3px;background:#2a5fa0;cursor:pointer;font-size:12px;padding:0}
.zelle:disabled{cursor:default}
.treffer{background:#ff4d6d}.wasser{background:#c9d9ea}.schiff{background:#5c6b7a}
.sichtschutz{font-size:22px;margin:40px 0}
');
?>
<div class="info" id="info"></div>
<div class="raster" id="raster"></div>
<div id="bereit"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    var GROESSEN = [5, 4, 3, 3, 2];
    var flotten, schuesse, am, zustand;

    // Zufällige Flotte: Schiffe dürfen sich nicht berühren
    function flotte() {
        var feld = [];
        for (var r = 0; r < 10; r++) feld.push(new Array(10).fill(false));
        GROESSEN.forEach(function (g) {
            var ok = false, tries = 0;
            while (!ok && tries++ < 500) {
                var waag = Math.random() < 0.5, r = Math.floor(Math.random() * 10), c = Math.floor(Math.random() * 10);
                var zellen = [], frei = true;
                for (var i = 0; i < g; i++) {
                    var rr = waag ? r : r + i, cc = waag ? c + i : c;
                    if (rr > 9 || cc > 9) { frei = false; break; }
                    for (var dr = -1; dr <= 1; dr++) for (var dc = -1; dc <= 1; dc++) {
                        var nr = rr + dr, nc = cc + dc;
                        if (nr >= 0 && nr < 10 && nc >= 0 && nc < 10 && feld[nr][nc]) frei = false;
                    }
                    zellen.push([rr, cc]);
                }
                if (frei) { zellen.forEach(function (z) { feld[z[0]][z[1]] = true; }); ok = true; }
            }
        });
        return feld;
    }

    function neu() {
        flotten = [flotte(), flotte()];
        schuesse = [[], []];
        am = 0; zustand = 'zug';
        zeigeBrett(); hinweis();
    }

    function hinweis(t) {
        document.getElementById('info').textContent = t || (namen[am] + ' schießt auf ' + namen[1 - am] + '.');
    }

    function zeigeBrett() {
        var raster = document.getElementById('raster');
        raster.innerHTML = '';
        var gegner = 1 - am;
        for (var r = 0; r < 10; r++) for (var c = 0; c < 10; c++) {
            var b = document.createElement('button');
            b.type = 'button';
            var geschossen = schuesse[am].some(function (s) { return s[0] === r && s[1] === c; });
            if (geschossen) {
                b.className = 'zelle ' + (flotten[gegner][r][c] ? 'treffer' : 'wasser');
                b.disabled = true;
            } else {
                b.className = 'zelle';
                (function (rr, cc) { b.addEventListener('click', function () { schiesse(rr, cc); }); })(r, c);
            }
            raster.appendChild(b);
        }
        document.getElementById('bereit').innerHTML = '';
    }

    function schiesse(r, c) {
        if (zustand !== 'zug') return;
        var gegner = 1 - am;
        schuesse[am].push([r, c]);
        var treffer = flotten[gegner][r][c];
        var alleTreffer = flotten[gegner].every(function (zeile, ri) { return zeile.every(function (z, ci) {
            return !z || schuesse[am].some(function (s) { return s[0] === ri && s[1] === ci; });
        }); });
        if (alleTreffer) {
            zustand = 'ende';
            zeigeBrett();
            hinweis(namen[am] + ' hat alle Schiffe versenkt und gewinnt!');
            couchErfolg('schiffe_sieg');
            return;
        }
        zeigeBrett();
        hinweis(treffer ? 'Treffer! Nochmal dran.' : 'Wasser.');
        zustand = 'pause';
        setTimeout(weiter, 1200);
    }

    // Sichtschutz: das Gerät wird an die nächste Person weitergegeben
    function weiter() {
        am = 1 - am;
        zustand = 'pause';
        document.getElementById('raster').innerHTML = '';
        document.getElementById('bereit').innerHTML =
            '<div class="sichtschutz">Gerät an ' + namen[am] + ' weitergeben.<br><button type="button" id="los">Ich bin ' + namen[am] + ' – los!</button></div>';
        document.getElementById('los').addEventListener('click', function () {
            zustand = 'zug';
            document.getElementById('bereit').innerHTML = '';
            zeigeBrett(); hinweis();
        });
        hinweis('');
    }

    document.getElementById('info').insertAdjacentHTML('afterend', '<p><button type="button" id="neu">Neues Spiel</button></p>');
    document.getElementById('neu').addEventListener('click', neu);
    neu();
})();
</script>
<?php couch_fuss(); ?>
