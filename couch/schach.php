<?php
// Version 1.1
// Schach (2 Personen am selben Gerät). Regeln: alle Züge inkl. Schach-Prüfung, Matt und Patt.
// Nicht enthalten: Rochade, en passant. Bauern werden automatisch zur Dame.
require_once __DIR__ . '/couch_lib.php';
couch_login();
$namen = couch_namen(2, 2);
couch_kopf('Schach', '
.brett{display:grid;grid-template-columns:repeat(8,1fr);max-width:400px;margin:0 auto;border:3px solid #ffd23f;border-radius:8px;overflow:hidden}
.feld{aspect-ratio:1;display:flex;align-items:center;justify-content:center;font-size:clamp(22px,7vw,36px);border:0;padding:0;cursor:pointer;color:#111}
.hell{background:#e9d8b4}.dunkel{background:#a57a4e}
.sel{box-shadow:inset 0 0 0 4px #ffd23f}.ziel{box-shadow:inset 0 0 0 4px #2fb344}
.figur-w{color:#fff;text-shadow:0 0 2px #000}
');
?>
<div class="info" id="info"></div>
<div class="brett" id="brett"></div>
<p><button id="neu" type="button">Neue Partie</button></p>
<script>
(function () {
    var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
    var SYM = { K:'♚', Q:'♛', R:'♜', B:'♝', N:'♞', P:'♟' };
    var START = ['rnbqkbnr','pppppppp','........','........','........','........','PPPPPPPP','RNBQKBNR'];
    var b, am, sel, ziele, ende;

    function neu() {
        b = START.map(function (zeile) {
            return zeile.split('').map(function (ch) {
                if (ch === '.') return null;
                var weiss = ch === ch.toUpperCase();
                return { c: weiss ? 'w' : 'b', t: ch.toUpperCase() };
            });
        });
        am = 'w'; sel = null; ziele = []; ende = false;
        zeichne(); hinweis();
    }

    function hinweis(text) {
        document.getElementById('info').textContent = text ||
            (namen[am === 'w' ? 0 : 1] + ' ist am Zug (' + (am === 'w' ? 'Weiß' : 'Schwarz') + ')' + (inSchach(b, am) ? ' – Schach!' : ''));
    }

    function kopie(bb) { return bb.map(function (z) { return z.slice(); }); }
    function innen(r, c) { return r >= 0 && r < 8 && c >= 0 && c < 8; }

    // Alle Züge einer Figur ohne Rücksicht auf Schach. Nur Angriffe: Bauern schlagen nur schräg.
    function roh(bb, r, c, nurAngriff) {
        var p = bb[r][c], out = [], dir = p.c === 'w' ? -1 : 1, z;
        function geh(dr, dc, weit) {
            var rr = r + dr, cc = c + dc;
            while (innen(rr, cc)) {
                if (!bb[rr][cc]) out.push([rr, cc]);
                else { if (bb[rr][cc].c !== p.c) out.push([rr, cc]); break; }
                if (!weit) break;
                rr += dr; cc += dc;
            }
        }
        if (p.t === 'P') {
            if (!nurAngriff && innen(r + dir, c) && !bb[r + dir][c]) {
                out.push([r + dir, c]);
                var start = p.c === 'w' ? 6 : 1;
                if (r === start && !bb[r + 2 * dir][c]) out.push([r + 2 * dir, c]);
            }
            [-1, 1].forEach(function (dc) {
                if (innen(r + dir, c + dc)) {
                    var ziel = bb[r + dir][c + dc];
                    if (nurAngriff || (ziel && ziel.c !== p.c)) out.push([r + dir, c + dc]);
                }
            });
        } else if (p.t === 'N') {
            [[1,2],[2,1],[-1,2],[-2,1],[1,-2],[2,-1],[-1,-2],[-2,-1]].forEach(function (d) {
                z = [r + d[0], c + d[1]];
                if (innen(z[0], z[1]) && (!bb[z[0]][z[1]] || bb[z[0]][z[1]].c !== p.c)) out.push(z);
            });
        } else if (p.t === 'K') {
            for (var dr = -1; dr <= 1; dr++) for (var dc = -1; dc <= 1; dc++) {
                if (dr || dc) {
                    z = [r + dr, c + dc];
                    if (innen(z[0], z[1]) && (!bb[z[0]][z[1]] || bb[z[0]][z[1]].c !== p.c)) out.push(z);
                }
            }
        } else {
            var diag = [[1,1],[1,-1],[-1,1],[-1,-1]], gerade = [[1,0],[-1,0],[0,1],[0,-1]];
            if (p.t === 'B' || p.t === 'Q') diag.forEach(function (d) { geh(d[0], d[1], true); });
            if (p.t === 'R' || p.t === 'Q') gerade.forEach(function (d) { geh(d[0], d[1], true); });
        }
        return out;
    }

    function angegriffen(bb, r, c, vonFarbe) {
        for (var i = 0; i < 8; i++) for (var j = 0; j < 8; j++) {
            var p = bb[i][j];
            if (p && p.c === vonFarbe && roh(bb, i, j, true).some(function (z) { return z[0] === r && z[1] === c; })) return true;
        }
        return false;
    }

    function inSchach(bb, farbe) {
        for (var i = 0; i < 8; i++) for (var j = 0; j < 8; j++) {
            if (bb[i][j] && bb[i][j].t === 'K' && bb[i][j].c === farbe) {
                return angegriffen(bb, i, j, farbe === 'w' ? 'b' : 'w');
            }
        }
        return false;
    }

    function legal(r, c) {
        var p = b[r][c];
        return roh(b, r, c, false).filter(function (z) {
            var t = kopie(b);
            t[z[0]][z[1]] = t[r][c]; t[r][c] = null;
            return !inSchach(t, p.c);
        });
    }

    function hatZug(farbe) {
        for (var i = 0; i < 8; i++) for (var j = 0; j < 8; j++) {
            if (b[i][j] && b[i][j].c === farbe && legal(i, j).length) return true;
        }
        return false;
    }

    function zeichne() {
        var brett = document.getElementById('brett');
        brett.innerHTML = '';
        for (var r = 0; r < 8; r++) for (var c = 0; c < 8; c++) {
            var f = document.createElement('button');
            f.type = 'button';
            f.className = 'feld ' + ((r + c) % 2 ? 'dunkel' : 'hell');
            var p = b[r][c];
            if (p) {
                f.textContent = SYM[p.t];
                if (p.c === 'w') f.classList.add('figur-w');
            }
            if (sel && sel[0] === r && sel[1] === c) f.classList.add('sel');
            if (ziele.some(function (z) { return z[0] === r && z[1] === c; })) f.classList.add('ziel');
            (function (rr, cc) { f.addEventListener('click', function () { klick(rr, cc); }); })(r, c);
            brett.appendChild(f);
        }
    }

    function klick(r, c) {
        if (ende) return;
        var p = b[r][c];
        if (sel && ziele.some(function (z) { return z[0] === r && z[1] === c; })) {
            zieh(sel[0], sel[1], r, c);
            return;
        }
        if (p && p.c === am) {
            sel = [r, c];
            ziele = legal(r, c);
        } else {
            sel = null; ziele = [];
        }
        zeichne();
    }

    function zieh(r1, c1, r2, c2) {
        var p = b[r1][c1];
        b[r2][c2] = p; b[r1][c1] = null;
        if (p.t === 'P' && (r2 === 0 || r2 === 7)) b[r2][c2] = { c: p.c, t: 'Q' };
        sel = null; ziele = [];
        am = am === 'w' ? 'b' : 'w';
        if (!hatZug(am)) {
            ende = true;
            if (inSchach(b, am)) {
                var sieger = am === 'w' ? namen[1] : namen[0];
                hinweis('Schachmatt! ' + sieger + ' gewinnt.');
                couchErfolg('schach_matt');
            } else {
                hinweis('Patt – Unentschieden.');
            }
        } else {
            hinweis();
        }
        zeichne();
    }

    document.getElementById('neu').addEventListener('click', neu);
    neu();
})();
</script>
<?php couch_fuss(); ?>
