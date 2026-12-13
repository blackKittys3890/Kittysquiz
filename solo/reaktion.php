<?php
// Version 1.0
// Reaktionstest (Solo): Fünf Runden. Sobald das Feld grün wird, so schnell wie möglich klicken. Zu frühes Klicken zählt als Fehlstart.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { header('Location: /index.php'); exit; }
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <title>Reaktionstest – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 420px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        #feld { height: 260px; border-radius: 18px; display: flex; align-items: center; justify-content: center; flex-direction: column;
            font-size: 22px; font-weight: 700; cursor: pointer; user-select: none; background: #4a1d3a; transition: background .1s; }
        #feld.warte { background: #8a2b2b; }
        #feld.gruen { background: #2fb344; }
        #feld.frueh { background: #c9a227; color: #2a1b00; }
        #info { margin-top: 14px; font-size: 18px; line-height: 1.6; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/solo/index.php">← Solo-Spiele</a></p>
        <h1>Reaktionstest</h1>
        <div id="feld">Klicke zum Starten</div>
        <div id="info">5 Runden. Wenn das Feld grün wird, sofort klicken.</div>
    </div>
    <script src="/couch/erfolg.js"></script>
    <script>
        (function () {
            var feld = document.getElementById('feld'), info = document.getElementById('info');
            var runde = 0, zeiten = [], startzeit = 0, timer = null, zustand = 'bereit';
            var GESAMT = 5;

            function neueRunde() {
                zustand = 'warte';
                feld.className = 'warte';
                feld.textContent = 'Warte auf Grün…';
                timer = setTimeout(function () {
                    zustand = 'gruen';
                    feld.className = 'gruen';
                    feld.textContent = 'JETZT!';
                    startzeit = performance.now();
                }, 1500 + Math.random() * 3000);
            }

            feld.addEventListener('click', function () {
                if (zustand === 'bereit') {
                    runde = 0; zeiten = [];
                    neueRunde();
                } else if (zustand === 'warte') {
                    clearTimeout(timer);
                    feld.className = 'frueh';
                    feld.textContent = 'Zu früh! Nochmal.';
                    zustand = 'warte';
                    timer = setTimeout(neueRunde, 1200);
                } else if (zustand === 'gruen') {
                    zeiten.push(Math.round(performance.now() - startzeit));
                    runde++;
                    if (runde >= GESAMT) {
                        var avg = Math.round(zeiten.reduce(function (a, b) { return a + b; }, 0) / zeiten.length);
                        zustand = 'bereit';
                        feld.className = '';
                        feld.textContent = 'Fertig! Klicke für ein neues Spiel.';
                        info.innerHTML = 'Deine Zeiten: ' + zeiten.join(' ms, ') + ' ms<br><strong>Durchschnitt: ' + avg + ' ms</strong>';
                        couchErfolg('reaktion_flink', avg);
                    } else {
                        zustand = 'warte';
                        feld.className = 'warte';
                        feld.textContent = 'Runde ' + (runde + 1) + ' von ' + GESAMT + ' – warte…';
                        timer = setTimeout(neueRunde, 800);
                    }
                }
            });
        })();
    </script>
</body>
</html>
<!-- Version 1.0 -->
