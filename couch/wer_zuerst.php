<?php
// Version 1.0
// Wer zuerst? (2 bis 4 Personen am selben Gerät): Sobald das Feld grün wird, drückt man den eigenen Knopf. Wer zu früh drückt, verliert die Runde.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/auth.php';
$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
$namen = array_slice(array_values(array_filter(array_map('trim', explode(',', (string)($_GET['n'] ?? ''))))), 0, 4);
while (count($namen) < 2) $namen[] = 'Spieler ' . (count($namen) + 1);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Wer zuerst? – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 460px; margin: 24px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 22px; }
        #feld { height: 160px; border-radius: 18px; display: flex; align-items: center; justify-content: center; font-size: 22px; font-weight: 700; background: #4a1d3a; margin-bottom: 14px; }
        #feld.warte { background: #8a2b2b; } #feld.gruen { background: #2fb344; }
        #knoepfe { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
        #knoepfe button { padding: 22px 8px; border: 0; border-radius: 16px; font-size: 18px; font-weight: 700; background: #3b2a6b; color: #fff; cursor: pointer; }
        #punkte { margin-top: 14px; font-size: 16px; line-height: 1.7; }
        button.neu { margin-top: 10px; padding: 10px 20px; border: 0; border-radius: 999px; font-weight: 700; background: #ffd23f; color: #2a1b00; cursor: pointer; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/couch/index.php">← Couch-Spiele</a></p>
        <h1>Wer zuerst?</h1>
        <div id="feld">Start drücken</div>
        <div id="knoepfe"></div>
        <div id="punkte"></div>
        <button class="neu" id="start" type="button">Start (5 Runden)</button>
    </div>
    <script>
        (function () {
            var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
            var feld = document.getElementById('feld'), knoepfe = document.getElementById('knoepfe'), punkteBox = document.getElementById('punkte');
            var punkte, runde, zustand = 'aus', timer = null, GESAMT = 5;
            namen.forEach(function (n, i) {
                var b = document.createElement('button');
                b.type = 'button'; b.textContent = n;
                b.addEventListener('click', function () { druecke(i); });
                knoepfe.appendChild(b);
            });
            function stand() { punkteBox.innerHTML = namen.map(function (n, i) { return n + ': ' + punkte[i]; }).join('<br>'); }
            function neueRunde() {
                runde++;
                if (runde > GESAMT) { ende(); return; }
                zustand = 'warte'; feld.className = 'warte';
                feld.textContent = 'Runde ' + runde + ' – warte auf Grün…';
                timer = setTimeout(function () {
                    zustand = 'gruen'; feld.className = 'gruen'; feld.textContent = 'JETZT!';
                }, 1500 + Math.random() * 3000);
            }
            function druecke(i) {
                if (zustand === 'aus') return;
                if (zustand === 'warte') {
                    clearTimeout(timer);
                    punkte[i] = Math.max(0, punkte[i] - 1);
                    feld.textContent = namen[i] + ' war zu früh!';
                    stand();
                    zustand = 'pause';
                    timer = setTimeout(neueRunde, 1500);
                } else if (zustand === 'gruen') {
                    punkte[i]++;
                    feld.textContent = namen[i] + ' gewinnt die Runde!';
                    stand();
                    zustand = 'pause';
                    timer = setTimeout(neueRunde, 1200);
                }
            }
            function ende() {
                zustand = 'aus'; feld.className = '';
                var besten = Math.max.apply(null, punkte);
                var sieger = namen.filter(function (n, i) { return punkte[i] === besten; });
                feld.textContent = 'Ende! Sieger: ' + sieger.join(', ');
            }
            document.getElementById('start').addEventListener('click', function () {
                clearTimeout(timer);
                punkte = namen.map(function () { return 0; }); runde = 0; stand();
                neueRunde();
            });
        })();
    </script>
</body>
</html>
<!-- Version 1.0 -->
