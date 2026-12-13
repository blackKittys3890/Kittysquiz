<?php
// Version 1.0
// Merkspiel (Solo): Das Feld leuchtet eine Reihenfolge auf. Merke sie und klicke sie nach. Die Reihe wird jede Runde länger.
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
    <title>Merkspiel – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 420px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 24px; }
        #raster { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin: 16px 0; }
        .feld { aspect-ratio: 1; border-radius: 14px; background: rgba(255,255,255,.12); border: 0; cursor: pointer; }
        .feld.an { background: #ffd23f; }
        .feld:disabled { cursor: default; }
        button.start { padding: 12px 26px; border: 0; border-radius: 999px; font-weight: 700; font-size: 16px; background: #ffd23f; color: #2a1b00; cursor: pointer; }
        #info { margin-top: 10px; font-size: 18px; line-height: 1.6; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/solo/index.php">← Solo-Spiele</a></p>
        <h1>Merkspiel</h1>
        <div id="raster"></div>
        <div id="info"><button class="start" id="start" type="button">Starten</button></div>
    </div>
    <script src="/couch/erfolg.js"></script>
    <script>
        (function () {
            var raster = document.getElementById('raster'), info = document.getElementById('info');
            var felder = [], folge = [], eingabe = [], lange = 3, sperre = true;

            for (var i = 0; i < 9; i++) {
                var b = document.createElement('button');
                b.className = 'feld'; b.type = 'button';
                (function (nr, knopf) {
                    knopf.addEventListener('click', function () { klick(nr); });
                })(i, b);
                felder.push(b); raster.appendChild(b);
            }

            function aufleuchten(nr, dauer) {
                return new Promise(function (ok) {
                    felder[nr].classList.add('an');
                    setTimeout(function () { felder[nr].classList.remove('an'); setTimeout(ok, 200); }, dauer);
                });
            }

            async function zeigeFolge() {
                sperre = true;
                info.textContent = 'Merke dir die Reihenfolge…';
                await new Promise(function (ok) { setTimeout(ok, 700); });
                for (var k = 0; k < folge.length; k++) await aufleuchten(folge[k], 600);
                eingabe = [];
                sperre = false;
                info.textContent = 'Du bist dran: ' + folge.length + ' Felder.';
            }

            function neueRunde() {
                folge.push(Math.floor(Math.random() * 9));
                zeigeFolge();
            }

            function klick(nr) {
                if (sperre) return;
                eingabe.push(nr);
                var k = eingabe.length - 1;
                if (eingabe[k] !== folge[k]) {
                    sperre = true;
                    info.innerHTML = 'Falsch! Du hast <strong>' + (folge.length - 1) + '</strong> Felder geschafft.<br>';
                    if (folge.length - 1 >= 8) couchErfolg('merk_meister', folge.length - 1);
                    info.appendChild(neuerStartKnopf());
                    return;
                }
                if (eingabe.length === folge.length) {
                    sperre = true;
                    info.textContent = 'Richtig!';
                    setTimeout(neueRunde, 900);
                }
            }

            function neuerStartKnopf() {
                var b = document.createElement('button');
                b.className = 'start'; b.type = 'button'; b.textContent = 'Nochmal';
                b.addEventListener('click', start);
                return b;
            }

            function start() {
                folge = []; eingabe = [];
                info.textContent = '';
                neueRunde();
            }

            document.getElementById('start').addEventListener('click', start);
        })();
    </script>
</body>
</html>
<!-- Version 1.0 -->
