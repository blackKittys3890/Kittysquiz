<?php
// Version 1.1
// Memory (1 bis 4 Personen am selben Gerät): 4x4 Karten, Paare finden. Wer das Paar findet, ist nochmal dran.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/auth.php';
$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$namen = array_slice(array_values(array_filter(array_map('trim', explode(',', (string)($_GET['n'] ?? ''))))), 0, 4);
if (!$namen) $namen = ['Spieler 1'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Memory – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 460px; margin: 24px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 22px; }
        #brett { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
        .karte { aspect-ratio: 1; border-radius: 12px; border: 0; font-size: 26px; font-weight: 800; background: #3b2a6b; color: #fff; cursor: pointer; }
        .karte.offen { background: #ffd23f; color: #2a1b00; }
        .karte.weg { background: #2fb344; color: #fff; cursor: default; }
        #info { font-size: 18px; margin: 12px 0; min-height: 28px; }
        #punkte { font-size: 16px; line-height: 1.7; }
        button.neu { padding: 10px 20px; border: 0; border-radius: 999px; font-weight: 700; background: #ffd23f; color: #2a1b00; cursor: pointer; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/couch/index.php">← Couch-Spiele</a></p>
        <h1>Memory</h1>
        <div id="info"></div>
        <div id="brett"></div>
        <div id="punkte"></div>
        <p><button class="neu" id="neu" type="button">Neues Spiel</button></p>
    </div>
    <script>
        (function () {
            var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
            var SYMBOLE = ['★','♥','♣','♦','▲','●','■','✿'];
            var brett = document.getElementById('brett'), info = document.getElementById('info'), punkteBox = document.getElementById('punkte');
            var karten, offen, am, punkte, sperre;
            function neu() {
                var paare = SYMBOLE.concat(SYMBOLE).sort(function () { return Math.random() - 0.5; });
                karten = paare.map(function (s) { return { s: s, zu: false, weg: false }; });
                offen = []; am = 0; punkte = namen.map(function () { return 0; }); sperre = false;
                zeichne(); zeigeStand(); hinweis();
            }
            function hinweis() { info.textContent = namen[am] + ' ist dran.'; }
            function zeigeStand() {
                punkteBox.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>');
            }
            function zeichne() {
                brett.innerHTML = '';
                karten.forEach(function (k, i) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'karte' + (k.weg ? ' weg' : (k.zu ? ' offen' : ''));
                    b.textContent = (k.zu || k.weg) ? k.s : '?';
                    b.addEventListener('click', function () { aufdecken(i); });
                    brett.appendChild(b);
                });
            }
            function aufdecken(i) {
                if (sperre || karten[i].zu || karten[i].weg) return;
                karten[i].zu = true; offen.push(i); zeichne();
                if (offen.length < 2) return;
                sperre = true;
                var a = offen[0], b = offen[1];
                setTimeout(function () {
                    if (karten[a].s === karten[b].s) {
                        karten[a].weg = karten[b].weg = true;
                        punkte[am]++;
                        info.textContent = 'Paar! ' + namen[am] + ' ist nochmal dran.';
                    } else {
                        karten[a].zu = karten[b].zu = false;
                        am = (am + 1) % namen.length;
                        hinweis();
                    }
                    offen = []; sperre = false; zeichne(); zeigeStand();
                    if (karten.every(function (k) { return k.weg; })) {
                        var besten = Math.max.apply(null, punkte);
                        var sieger = namen.filter(function (n, i) { return punkte[i] === besten; });
                        info.textContent = 'Ende! Gewinner: ' + sieger.join(', ') + ' (' + besten + ' Paare)';
                        couchErfolg('memory_paare', besten);
                    }
                }, 900);
            }
            document.getElementById('neu').addEventListener('click', neu);
            neu();
        })();
    </script>
</body>
</html>
<!-- Version 1.0 -->
