<?php
// Version 1.1
// Vier gewinnt (2 Personen am selben Gerät): 7 Spalten, 6 Reihen. Wer zuerst vier in einer Reihe hat, gewinnt.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/auth.php';
$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$namen = array_slice(array_values(array_filter(array_map('trim', explode(',', (string)($_GET['n'] ?? ''))))), 0, 2);
while (count($namen) < 2) $namen[] = 'Spieler ' . (count($namen) + 1);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Vier gewinnt – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 460px; margin: 24px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 22px; }
        #brett { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; background: #1d4fb3; padding: 10px; border-radius: 16px; }
        .loch { aspect-ratio: 1; border-radius: 50%; background: #0b1a3d; border: 0; cursor: pointer; }
        .loch.r { background: #ff4d6d; } .loch.g { background: #ffd23f; }
        #info { font-size: 20px; margin: 14px 0; min-height: 28px; }
        button.neu { padding: 10px 20px; border: 0; border-radius: 999px; font-weight: 700; background: #ffd23f; color: #2a1b00; cursor: pointer; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/couch/index.php">← Couch-Spiele</a></p>
        <h1>Vier gewinnt</h1>
        <div id="info"></div>
        <div id="brett"></div>
        <p><button class="neu" id="neu" type="button">Neues Spiel</button></p>
    </div>
    <script>
        (function () {
            var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
            var brett = document.getElementById('brett'), info = document.getElementById('info');
            var R = 6, S = 7, feld, am, ende;
            function neu() {
                feld = []; for (var r = 0; r < R; r++) { feld.push(new Array(S).fill(0)); }
                am = 1; ende = false; zeichne(); hinweis();
            }
            function hinweis(text) {
                info.textContent = text || (namen[am - 1] + ' ist dran (' + (am === 1 ? 'rot' : 'gelb') + ')');
            }
            function zeichne() {
                brett.innerHTML = '';
                for (var r = R - 1; r >= 0; r--) {
                    for (var s = 0; s < S; s++) {
                        var b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'loch' + (feld[r][s] === 1 ? ' r' : feld[r][s] === 2 ? ' g' : '');
                        (function (spalte) { b.addEventListener('click', function () { setze(spalte); }); })(s);
                        brett.appendChild(b);
                    }
                }
            }
            function setze(s) {
                if (ende) return;
                for (var r = 0; r < R; r++) {
                    if (feld[r][s] === 0) { feld[r][s] = am; break; }
                    if (r === R - 1) return;
                }
                if (gewinn(am)) { ende = true; zeichne(); hinweis(namen[am - 1] + ' gewinnt!'); couchErfolg('vier_sieg'); return; }
                if (feld.every(function (z) { return z.every(function (x) { return x !== 0; }); })) { ende = true; zeichne(); hinweis('Unentschieden!'); return; }
                am = am === 1 ? 2 : 1;
                zeichne(); hinweis();
            }
            function gewinn(p) {
                var richtungen = [[0,1],[1,0],[1,1],[1,-1]];
                for (var r = 0; r < R; r++) for (var s = 0; s < S; s++) {
                    if (feld[r][s] !== p) continue;
                    for (var k = 0; k < 4; k++) {
                        var dr = richtungen[k][0], ds = richtungen[k][1], n = 0;
                        for (var i = 0; i < 4; i++) {
                            var rr = r + dr * i, ss = s + ds * i;
                            if (rr < 0 || rr >= R || ss < 0 || ss >= S || feld[rr][ss] !== p) break;
                            n++;
                        }
                        if (n === 4) return true;
                    }
                }
                return false;
            }
            document.getElementById('neu').addEventListener('click', neu);
            neu();
        })();
    </script>
</body>
</html>
<!-- Version 1.0 -->
