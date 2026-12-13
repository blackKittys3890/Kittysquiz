<?php
// Version 1.1
// Wer ist es? (2 Personen am selben Gerät): Jede Person wählt ein geheimes Tier. Reihum stellt man eine Ja/Nein-Frage oder rät das Tier der anderen Person. Wer es zuerst errät, gewinnt. Streichen geht per Klick auf die Karte.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(2, 2);
couch_kopf('Wer ist es?', '
.karten{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin:10px 0}
.karte{padding:8px 2px;font-size:12px;border-radius:12px;background:#3b2a6b;color:#fff}
.karte .e{display:block;font-size:26px}
.karte.weg{background:#2b2b2b;opacity:.35;text-decoration:line-through}
.fragen button{font-size:13px}
.sichtschutz{font-size:20px;margin:30px 0;line-height:1.6}
.modus-raten{background:#ff8a3d}
');
?>
<div class="info" id="info"></div>
<div id="bereich"></div>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    // Tiere mit Merkmalen: [Flügel, im Wasser, größer als Hund, Fell oder Federn]
    var TIERE = [
        ['Adler', '🦅', [1,0,1,1]], ['Pinguin', '🐧', [1,1,0,1]], ['Hai', '🦈', [0,1,1,0]], ['Hund', '🐶', [0,0,0,1]],
        ['Katze', '🐱', [0,0,0,1]], ['Pferd', '🐴', [0,0,1,1]], ['Elefant', '🐘', [0,0,1,0]], ['Fisch', '🐟', [0,1,0,0]],
        ['Schildkröte', '🐢', [0,0,0,0]], ['Eule', '🦉', [1,0,0,1]], ['Bär', '🐻', [0,0,1,1]], ['Schlange', '🐍', [0,0,0,0]]
    ];
    var MERKMALE = ['Hat Flügel', 'Lebt im Wasser', 'Größer als ein Hund', 'Hat Fell oder Federn'];
    var geheim, weg, am, modusRaten, bereich = document.getElementById('bereich'), info = document.getElementById('info');

    function neu() {
        geheim = [null, null];
        weg = [[], []];
        am = 0; modusRaten = false;
        waehleGeheim(0);
    }

    function waehleGeheim(spieler) {
        bereich.innerHTML = '<div class="sichtschutz">Gerät an <strong>' + namen[spieler] + '</strong>. Wähle dein geheimes Tier.<br>'
            + '<button type="button" id="los">Ich bin ' + namen[spieler] + ' – los!</button></div>';
        info.textContent = '';
        document.getElementById('los').addEventListener('click', function () {
            var z = document.createElement('div');
            z.className = 'karten';
            TIERE.forEach(function (t, i) {
                var b = document.createElement('button');
                b.type = 'button'; b.className = 'karte';
                b.innerHTML = '<span class="e">' + t[1] + '</span>' + t[0];
                b.addEventListener('click', function () {
                    geheim[spieler] = i;
                    if (spieler === 0) waehleGeheim(1);
                    else { am = 0; sichtschutzZug(); }
                });
                z.appendChild(b);
            });
            bereich.innerHTML = '<p>Dein geheimes Tier (der andere sieht es nicht):</p>';
            bereich.appendChild(z);
        });
    }

    function sichtschutzZug() {
        bereich.innerHTML = '<div class="sichtschutz">Gerät an <strong>' + namen[am] + '</strong>.<br>'
            + '<button type="button" id="los">Ich bin ' + namen[am] + ' – los!</button></div>';
        info.textContent = '';
        document.getElementById('los').addEventListener('click', zug);
    }

    function zug() {
        var opp = 1 - am;
        var html = '<p><strong>' + namen[am] + '</strong> ist dran. Frage stellen oder raten.</p>'
            + '<div class="fragen">' + MERKMALE.map(function (m, k) {
                return '<button type="button" data-k="' + k + '">' + m + '?</button>';
            }).join('') + '</div>'
            + '<p><button type="button" id="rate" class="' + (modusRaten ? 'modus-raten' : '') + '">'
            + (modusRaten ? 'Rate-Modus an' : 'Raten') + '</button></p>'
            + '<p class="hinweis">Tippe auf eine Karte: streicht sie durch' + (modusRaten ? ' – im Rate-Modus wird geraten.' : '.') + '</p>'
            + '<div class="karten" id="karten"></div>';
        bereich.innerHTML = html;
        info.textContent = modusRaten ? 'Im Rate-Modus: Karte antippen, um das Tier zu raten.' : 'Stelle eine Frage oder streiche Karten.';

        var karten = document.getElementById('karten');
        TIERE.forEach(function (t, i) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'karte' + (weg[am].indexOf(i) >= 0 ? ' weg' : '');
            b.innerHTML = '<span class="e">' + t[1] + '</span>' + t[0];
            b.addEventListener('click', function () {
                if (modusRaten) { raten(i); return; }
                if (weg[am].indexOf(i) >= 0) weg[am].splice(weg[am].indexOf(i), 1);
                else weg[am].push(i);
                zug();
            });
            karten.appendChild(b);
        });
        bereich.querySelectorAll('.fragen button').forEach(function (b) {
            b.addEventListener('click', function () { frage(parseInt(b.dataset.k, 10)); });
        });
        document.getElementById('rate').addEventListener('click', function () {
            modusRaten = !modusRaten;
            zug();
        });
    }

    // Die andere Person beantwortet die Frage mit Ja oder Nein
    function frage(k) {
        var opp = 1 - am;
        bereich.innerHTML = '<div class="sichtschutz">Gerät an <strong>' + namen[opp] + '</strong>.<br>'
            + 'Frage an dein Tier: <strong>' + MERKMALE[k] + '?</strong><br>'
            + '<button type="button" id="ja">Ja</button> <button type="button" id="nein">Nein</button></div>';
        info.textContent = '';
        var antwort = function (ja) {
            var richtig = TIERE[geheim[opp]][2][k] === 1;
            var ergebnis = ja ? 'Ja' : 'Nein';
            bereich.innerHTML = '<p><strong>' + namen[am] + '</strong> hat gefragt: „' + MERKMALE[k] + '?“</p>'
                + '<p>Antwort: <strong>' + ergebnis + '</strong></p>'
                + '<p><button type="button" id="weiter">Weiter</button></p>';
            info.textContent = '';
            document.getElementById('weiter').addEventListener('click', function () {
                am = opp; modusRaten = false;
                sichtschutzZug();
            });
        };
        document.getElementById('ja').addEventListener('click', function () { antwort(true); });
        document.getElementById('nein').addEventListener('click', function () { antwort(false); });
    }

    function raten(i) {
        var opp = 1 - am;
        if (i === geheim[opp]) {
            bereich.innerHTML = '<p>Richtig! <strong>' + namen[am] + '</strong> hat das Tier erraten und gewinnt!</p>'
                + '<button type="button" id="neu2">Neues Spiel</button>';
            info.textContent = 'Gewinner: ' + namen[am];
            couchErfolg('wer_errat');
            document.getElementById('neu2').addEventListener('click', neu);
            return;
        }
        bereich.innerHTML = '<p>Leider falsch.</p><p><button type="button" id="weiter">Weiter</button></p>';
        document.getElementById('weiter').addEventListener('click', function () {
            am = opp; modusRaten = false;
            sichtschutzZug();
        });
        info.textContent = '';
    }

    neu();
})();
</script>
<?php couch_fuss(); ?>
