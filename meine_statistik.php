<?php
// Version 1.2
// Persönliche Statistik für angemeldete Nutzer (Quiz-Duell). Gäste haben keine Statistik.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user || !empty($user['guest'])) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

function ms_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$st = db()->prepare('SELECT COUNT(*) AS gesamt, SUM(points > 0) AS richtig, COUNT(DISTINCT room_id) AS raeume,
        AVG(CASE WHEN points > 0 THEN ms END) AS schnitt_ms, MIN(CASE WHEN points > 0 THEN ms END) AS schnellst_ms,
        SUM(points) AS punkte
    FROM kr_quiz_answers WHERE discord_id = ?');
$st->execute([$me]);
$g = $st->fetch() ?: [];
$gesamt = (int)($g['gesamt'] ?? 0);
$richtig = (int)($g['richtig'] ?? 0);
$quote = $gesamt > 0 ? round($richtig * 100 / $gesamt) : 0;

$st = db()->prepare('SELECT r.mode, COUNT(DISTINCT a.room_id) AS raeume, COUNT(*) AS antworten, SUM(a.points > 0) AS richtig
    FROM kr_quiz_answers a JOIN kr_rooms r ON r.id = a.room_id
    WHERE a.discord_id = ? GROUP BY r.mode ORDER BY antworten DESC');
$st->execute([$me]);
$modi = $st->fetchAll();

$st = db()->prepare('SELECT COUNT(DISTINCT a.room_id) FROM kr_quiz_answers a JOIN kr_rooms r ON r.id = a.room_id WHERE a.discord_id = ? AND r.host_id = ?');
$st->execute([$me, $me]);
$eigene = (int)$st->fetchColumn();

// Board (Punkte-Spielfeld): Runden, Teampunkte und Siege aus dem letzten Stand der Räume
$st = db()->prepare("SELECT COUNT(DISTINCT rp.room_id) AS runden, COALESCE(SUM(t.points), 0) AS teampunkte
    FROM kr_room_players rp
    JOIN kr_rooms r ON r.id = rp.room_id AND r.mode = 'punkte'
    LEFT JOIN kr_teams t ON t.id = rp.team_id
    WHERE rp.discord_id = ?");
$st->execute([$me]);
$board = $st->fetch() ?: ['runden' => 0, 'teampunkte' => 0];

$st = db()->prepare("SELECT COUNT(*) FROM kr_room_players rp
    JOIN kr_rooms r ON r.id = rp.room_id AND r.mode = 'punkte'
    JOIN kr_teams t ON t.id = rp.team_id
    WHERE rp.discord_id = ? AND t.points > 0
      AND t.points = (SELECT MAX(t2.points) FROM kr_teams t2 WHERE t2.room_id = t.room_id)");
$st->execute([$me]);
$boardSiege = (int)$st->fetchColumn();

// Punkteverlauf: wie oft meine Teams Punkte bekommen oder verloren haben und der größte Zug
$st = db()->prepare("SELECT COUNT(*) AS zuege, COALESCE(MAX(b.delta), 0) AS bestzug FROM kr_board_log b
    JOIN kr_room_players rp ON rp.room_id = b.room_id AND rp.team_id = b.team_id
    WHERE rp.discord_id = ?");
$st->execute([$me]);
$boardVerlauf = $st->fetch() ?: ['zuege' => 0, 'bestzug' => 0];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Meine Statistik – KittysQuiz</title>
    <style>
        body { margin:0; min-height:100vh; font-family: system-ui, sans-serif; color:#fff; padding:20px; box-sizing:border-box;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        .card { max-width:720px; margin:14px auto; background: rgba(255,255,255,.08); border-radius:16px; padding:16px; }
        .grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:10px; }
        .kachel { background: rgba(255,255,255,.08); border-radius:12px; padding:12px; text-align:center; }
        .kachel b { display:block; font-size:26px; }
        table { width:100%; border-collapse: collapse; }
        td, th { padding:6px; border-bottom:1px solid rgba(255,255,255,.1); text-align:left; }
        .muted { opacity:.75; font-size:14px; }
        a { color:#9ff0ff; }
    </style>
</head>
<body>
    <p style="max-width:720px;margin:0 auto"><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a> · <a href="/erfolge.php">🏆 Erfolge</a></p>
    <div class="card">
        <h2>📊 Meine Statistik</h2>
        <p class="muted">Quiz-Duell. Gezählt werden nur Antworten, die du angemeldet gegeben hast.</p>
        <div class="grid">
            <div class="kachel"><b><?= $gesamt ?></b>Antworten</div>
            <div class="kachel"><b><?= $richtig ?></b>richtig</div>
            <div class="kachel"><b><?= $quote ?> %</b>Trefferquote</div>
            <div class="kachel"><b><?= (int)($g['raeume'] ?? 0) ?></b>Räume</div>
            <div class="kachel"><b><?= (int)($g['punkte'] ?? 0) ?></b>Punkte</div>
            <div class="kachel"><b><?= $eigene ?></b>als Gastgeber</div>
            <div class="kachel"><b><?= $g['schnellst_ms'] !== null ? round($g['schnellst_ms'] / 1000, 2) . ' s' : '–' ?></b>schnellste richtige Antwort</div>
            <div class="kachel"><b><?= $g['schnitt_ms'] !== null ? round($g['schnitt_ms'] / 1000, 2) . ' s' : '–' ?></b>Ø Zeit richtig</div>
        </div>
    </div>
    <div class="card">
        <h2>Board (Punkte-Spielfeld)</h2>
        <div class="grid">
            <div class="kachel"><b><?= (int)$board['runden'] ?></b>Runden</div>
            <div class="kachel"><b><?= $boardSiege ?></b>Siege mit dem Team</div>
            <div class="kachel"><b><?= (int)$board['teampunkte'] ?></b>Teampunkte (letzter Stand)</div>
            <div class="kachel"><b><?= (int)$boardVerlauf['zuege'] ?></b>Punktezüge</div>
            <div class="kachel"><b><?= (int)$boardVerlauf['bestzug'] ?></b>Bester Zug</div>
        </div>
    </div>
    <div class="card">
        <h2>Nach Modus</h2>
        <?php if (!$modi): ?>
            <p class="muted">Noch keine Quiz-Runden gespielt.</p>
        <?php else: ?>
            <table>
                <tr><th>Modus</th><th>Räume</th><th>Antworten</th><th>Richtig</th></tr>
                <?php foreach ($modi as $m): ?>
                    <tr><td><?= ms_h($m['mode']) ?></td><td><?= (int)$m['raeume'] ?></td><td><?= (int)$m['antworten'] ?></td><td><?= (int)$m['richtig'] ?></td></tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>
<!-- Version 1.2 -->
