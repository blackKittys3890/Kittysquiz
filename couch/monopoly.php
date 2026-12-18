<?php
// Version 1.0
// DJ Monopoly (2 bis 4 Personen am selben Gerät): Straßen, Bahnhöfe und Werke kaufen, Miete kassieren, bis nur noch einer übrig ist.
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
    <title>DJ Monopoly – KittysQuiz</title>
    <style>
        body { margin: 0; padding: 18px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); text-align: center; }
        a { color: #9ff0ff; }
        .card { max-width: 520px; margin: 14px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 18px; text-align: left; }
        h1 { text-align: center; margin: 4px 0 10px; }
        #kopf { text-align: center; font-size: 17px; font-weight: 700; margin-bottom: 10px; min-height: 26px; }
        #log { background: rgba(0,0,0,.25); border-radius: 14px; padding: 12px; min-height: 60px; font-size: 15px; line-height: 1.5; margin-bottom: 12px; }
        #spieler { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px; }
        .sp { background: rgba(255,255,255,.08); border-radius: 12px; padding: 8px 10px; font-size: 14px; border: 2px solid transparent; }
        .sp.aktiv { border-color: #ffd23f; }
        .sp.raus { opacity: .35; text-decoration: line-through; }
        #aktionen { display: flex; gap: 10px; flex-wrap: wrap; justify-content: center; margin-bottom: 12px; }
        button.akt { padding: 12px 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 16px; background: #3b2a6b; color: #fff; cursor: pointer; }
        button.akt.gold { background: #ffd23f; color: #2a1b00; }
        button.akt:disabled { opacity: .35; cursor: default; }
        #feld { display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px; font-size: 11px; }
        .fz { background: rgba(255,255,255,.08); border-radius: 8px; padding: 4px 3px; min-height: 44px; position: relative; }
        .fz.hier { outline: 2px solid #ffd23f; }
        .fz .own { display: block; height: 4px; border-radius: 2px; margin-top: 3px; }
        .hinweis { font-size: 13px; opacity: .8; text-align: center; margin-top: 6px; }
    </style>
</head>
<body>
    <div class="card">
        <p><a href="/couch/index.php">← Couch-Spiele</a></p>
        <h1>DJ Monopoly</h1>
        <div id="kopf"></div>
        <div id="log">Start drücken, um die Runde zu beginnen.</div>
        <div id="spieler"></div>
        <div id="aktionen">
            <button class="akt gold" id="wuerfeln" type="button">Würfeln</button>
            <button class="akt" id="kaufen" type="button" disabled>Kaufen</button>
            <button class="akt" id="weiter" type="button" disabled>Weiter</button>
            <button class="akt" id="neu" type="button">Neues Spiel</button>
        </div>
        <div id="feld"></div>
        <p class="hinweis">Jeder startet mit 1500. Wer pleite geht, scheidet aus. Die Farbleiste zeigt den Besitzer.</p>
    </div>
    <script>
        (function () {
            var namen = <?= json_encode($namen, JSON_UNESCAPED_UNICODE) ?>;
            var FARBEN = ['#ff6b6b', '#4dabf7', '#51cf66', '#ffd43b'];
            // Typ: start, prop (Straße, Gruppe), bahn, werk, steuer, karte, frei, jail, geh_jail
            var FELDER = [
                ['Los', 'start'],
                ['Club Alpha', 'prop', 60, 2, 'a'], ['Ereignis', 'karte'], ['Plattenladen Süd', 'prop', 60, 4, 'a'],
                ['Steuer', 'steuer', 200], ['Bahnhof Nord', 'bahn', 200], ['Sound Straße', 'prop', 100, 6, 'b'],
                ['Ereignis', 'karte'], ['Bass Gasse', 'prop', 100, 6, 'b'], ['Ruhe-Raum', 'frei'],
                ['Gefängnis', 'jail'], ['Vinyl Weg', 'prop', 140, 10, 'c'], ['Stromwerk', 'werk', 150],
                ['Mixer Platz', 'prop', 140, 10, 'c'], ['Turntable Str.', 'prop', 160, 12, 'c'], ['Bahnhof West', 'bahn', 200],
                ['Beat Boulevard', 'prop', 180, 14, 'd'], ['Ereignis', 'karte'], ['Remix Ring', 'prop', 180, 14, 'd'], ['Hitparade', 'prop', 200, 16, 'd'],
                ['Frei Parken', 'frei'], ['Disco Damm', 'prop', 220, 18, 'e'], ['Ereignis', 'karte'], ['Groove Gasse', 'prop', 220, 18, 'e'], ['Festival Feld', 'prop', 240, 20, 'e'],
                ['Bahnhof Süd', 'bahn', 200], ['Rave Ring', 'prop', 260, 22, 'f'], ['Clubbing Weg', 'prop', 260, 22, 'f'], ['Wasserwerk', 'werk', 150], ['Stage Street', 'prop', 280, 24, 'f'],
                ['Ab in den Bass-Knast', 'geh_jail'], ['Bühne Blau', 'prop', 300, 26, 'g'], ['Bühne Rot', 'prop', 300, 26, 'g'], ['Ereignis', 'karte'], ['Bühne Gold', 'prop', 320, 28, 'g'],
                ['Bahnhof Ost', 'bahn', 200], ['Ereignis', 'karte'], ['Premium Pfad', 'prop', 350, 35, 'h'], ['Luxus-Steuer', 'steuer', 100], ['Hall of Fame', 'prop', 400, 50, 'h']
            ];
            var KARTEN = [
                ['Tantiemen-Überweisung: +100', 100], ['Studiomiete: -50', -50],
                ['Bonus vom Label: +150', 150], ['Gage für den Abend: +75', 75]
            ];
            var GRUPPEN = {};
            FELDER.forEach(function (f, i) { if (f[1] === 'prop') { (GRUPPEN[f[4]] = GRUPPEN[f[4]] || []).push(i); } });

            var kopf = document.getElementById('kopf'), log = document.getElementById('log'), spielerBox = document.getElementById('spieler');
            var feldBox = document.getElementById('feld');
            var bWuerfeln = document.getElementById('wuerfeln'), bKaufen = document.getElementById('kaufen'), bWeiter = document.getElementById('weiter');
            var spieler, besitz, aktuell, gewuerfelt, nachricht, offenerKauf, laeuft;

            function neu() {
                spieler = namen.map(function (n, i) { return { name: n, geld: 1500, pos: 0, raus: false, farbe: FARBEN[i], jailRunden: 0 }; });
                besitz = {}; aktuell = 0; gewuerfelt = false; offenerKauf = null; laeuft = true;
                bWuerfeln.disabled = false; bKaufen.disabled = true; bWeiter.disabled = true;
                nachricht = 'Viel Spaß! ' + spieler[0].name + ' ist am Zug.';
                zeige();
            }
            function naechster(i) { var n = (i + 1) % spieler.length; while (spieler[n].raus) n = (n + 1) % spieler.length; return n; }
            function besitzerIdx(feld) { return besitz[feld] === undefined ? -1 : besitz[feld]; }
            function bahnenVon(j) { return FELDER.reduce(function (s, f, i) { return s + (f[1] === 'bahn' && besitzerIdx(i) === j ? 1 : 0); }, 0); }
            function werkeVon(j) { return FELDER.reduce(function (s, f, i) { return s + (f[1] === 'werk' && besitzerIdx(i) === j ? 1 : 0); }, 0); }
            function miete(feld, wurf) {
                var f = FELDER[feld], j = besitzerIdx(feld);
                if (f[1] === 'prop') {
                    var basis = f[3];
                    var alle = GRUPPEN[f[4]].every(function (k) { return besitzerIdx(k) === j; });
                    return alle ? basis * 2 : basis;
                }
                if (f[1] === 'bahn') return 25 * bahnenVon(j);
                if (f[1] === 'werk') return (werkeVon(j) >= 2 ? 10 : 4) * wurf;
                return 0;
            }
            function kaufPreis(feld) { return FELDER[feld][2]; }
            function kannKaufen(feld) {
                var t = FELDER[feld][1];
                return (t === 'prop' || t === 'bahn' || t === 'werk') && besitzerIdx(feld) === -1;
            }
            function zahle(von, an, betrag) {
                spieler[von].geld -= betrag;
                if (an !== null && an !== undefined) spieler[an].geld += betrag;
            }
            function pruefePleite(j) {
                if (spieler[j].geld < 0 && !spieler[j].raus) {
                    spieler[j].raus = true;
                    Object.keys(besitz).forEach(function (k) { if (besitz[k] === j) delete besitz[k]; });
                    nachricht += ' ' + spieler[j].name + ' ist pleite und scheidet aus!';
                }
            }
            function aktiveZahl() { return spieler.filter(function (s) { return !s.raus; }).length; }

            function ziehe(wert) {
                var s = spieler[aktuell];
                if (s.jailRunden > 0) {
                    s.jailRunden--;
                    nachricht = s.name + ' sitzt im Bass-Knast und setzt diese Runde aus.';
                    return 'ende';
                }
                var alt = s.pos;
                s.pos = (s.pos + wert) % 40;
                if (s.pos < alt) { s.geld += 200; nachricht = s.name + ' kassiert 200 beim Los. '; } else { nachricht = ''; }
                return landen(wert);
            }
            function landen(wert) {
                var s = spieler[aktuell], f = FELDER[s.pos];
                nachricht += s.name + ' landet auf ' + f[0] + '. ';
                var t = f[1];
                if (t === 'geh_jail') { s.pos = 10; s.jailRunden = 1; nachricht += 'Ab in den Bass-Knast! '; return 'ende'; }
                if (t === 'steuer') { zahle(aktuell, null, f[2]); nachricht += 'Steuer: ' + f[2] + '. '; }
                else if (t === 'karte') {
                    var k = KARTEN[Math.floor(Math.random() * KARTEN.length)];
                    zahle(aktuell, null, -k[1]); nachricht += 'Ereignis: ' + k[0] + '. ';
                }
                else if (kannKaufen(s.pos)) {
                    if (s.geld >= kaufPreis(s.pos)) { offenerKauf = s.pos; nachricht += 'Kaufen für ' + kaufPreis(s.pos) + '? '; }
                    else nachricht += 'Zu teuer, du kannst es dir nicht leisten. ';
                }
                else if (besitzerIdx(s.pos) !== -1 && besitzerIdx(s.pos) !== aktuell) {
                    var j = besitzerIdx(s.pos), m = miete(s.pos, wert);
                    zahle(aktuell, j, m);
                    nachricht += 'Miete ' + m + ' an ' + spieler[j].name + '. ';
                    pruefePleite(aktuell);
                }
                return 'ende';
            }

            bWuerfeln.addEventListener('click', function () {
                if (!laeuft || gewuerfelt) return;
                var a = 1 + Math.floor(Math.random() * 6), b = 1 + Math.floor(Math.random() * 6);
                gewuerfelt = true;
                bWuerfeln.disabled = true;
                nachricht = spieler[aktuell].name + ' würfelt ' + a + ' + ' + b + ' = ' + (a + b) + '. ';
                var s = spieler[aktuell];
                if (s.jailRunden > 0) {
                    s.jailRunden--; nachricht = s.name + ' sitzt im Bass-Knast und setzt diese Runde aus.';
                } else {
                    var alt = s.pos;
                    s.pos = (s.pos + a + b) % 40;
                    if (s.pos < alt) { s.geld += 200; nachricht += 'Los passiert: +200. '; }
                    if (a + b) { landen(a + b); }
                }
                pruefePleite(aktuell);
                bWeiter.disabled = false;
                bKaufen.disabled = !offenerKauf && offenerKauf !== 0;
                pruefeEnde();
                zeige();
            });
            bKaufen.addEventListener('click', function () {
                if (offenerKauf === null) return;
                var s = spieler[aktuell], p = kaufPreis(offenerKauf);
                s.geld -= p; besitz[offenerKauf] = aktuell;
                nachricht = s.name + ' kauft ' + FELDER[offenerKauf][0] + ' für ' + p + '.';
                offenerKauf = null; bKaufen.disabled = true;
                zeige();
            });
            bWeiter.addEventListener('click', function () {
                if (!laeuft) return;
                offenerKauf = null;
                aktuell = naechster(aktuell);
                gewuerfelt = false;
                bWuerfeln.disabled = false; bWeiter.disabled = true; bKaufen.disabled = true;
                nachricht = spieler[aktuell].name + ' ist am Zug.';
                zeige();
            });
            document.getElementById('neu').addEventListener('click', neu);

            function pruefeEnde() {
                if (aktiveZahl() <= 1) {
                    laeuft = false;
                    var gewinner = spieler.filter(function (s) { return !s.raus; })[0];
                    nachricht = gewinner ? gewinner.name + ' gewinnt das Spiel!' : 'Keiner übrig.';
                    bWuerfeln.disabled = true; bWeiter.disabled = true; bKaufen.disabled = true;
                }
            }

            function zeige() {
                var s = spieler[aktuell];
                kopf.textContent = laeuft ? 'Am Zug: ' + s.name : 'Spiel vorbei';
                log.textContent = nachricht;
                if (offenerKauf !== null) bKaufen.disabled = false;
                spielerBox.innerHTML = '';
                spieler.forEach(function (sp, i) {
                    var d = document.createElement('div');
                    d.className = 'sp' + (i === aktuell && laeuft ? ' aktiv' : '') + (sp.raus ? ' raus' : '');
                    d.style.borderLeftColor = sp.farbe; d.style.borderLeftWidth = '6px';
                    var anz = Object.keys(besitz).filter(function (k) { return besitz[k] === i; }).length;
                    d.textContent = sp.name + ' · ' + sp.geld + ' · ' + anz + ' Felder';
                    spielerBox.appendChild(d);
                });
                feldBox.innerHTML = '';
                FELDER.forEach(function (f, i) {
                    var d = document.createElement('div');
                    d.className = 'fz' + (laeuft && spieler[aktuell].pos === i ? ' hier' : '');
                    d.textContent = f[0];
                    var j = besitzerIdx(i);
                    if (j !== -1) {
                        var bar = document.createElement('span');
                        bar.className = 'own'; bar.style.background = spieler[j].farbe;
                        d.appendChild(bar);
                    }
                    feldBox.appendChild(d);
                });
            }
            neu();
        })();
    </script>
</body>
</html>
