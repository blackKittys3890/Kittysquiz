<?php
// Version 1.0
// Turnier-Modus: Der Host legt Teams an (2, 4, 8 oder 16), die Reihenfolge bestimmt die erste Runde
// (oder "Zufall mischen"). Nach jedem Spiel schlägt die Seite den Sieger mit mehr Punkten vor,
// der Host bestätigt oder ändert ihn. Die Sieger treten danach automatisch gegeneinander an.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function tu_h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$user = $_SESSION['discord_user'] ?? null;
if (!$user || is_guest()) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

if (empty($_SESSION['tu_csrf'])) $_SESSION['tu_csrf'] = bin2hex(random_bytes(16));

$tid = (int)($_GET['id'] ?? 0);
$flash = $_SESSION['tu_flash'] ?? '';
unset($_SESSION['tu_flash']);

function tu_flash(string $t): void { $_SESSION['tu_flash'] = $t; }

// Aktionen (nur POST, mit CSRF-Schutz)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $back = 'turnier.php' . ($tid ? '?id=' . $tid : '');
    try {
        if (!hash_equals($_SESSION['tu_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sitzung abgelaufen. Bitte Seite neu laden.');
        }

        if ($action === 'create') {
            $name = trim((string)($_POST['name'] ?? ''));
            $teams = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($_POST['teams'] ?? '')))));
            if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Bitte einen Turniernamen angeben (höchstens 100 Zeichen).');
            if (!in_array(count($teams), [2, 4, 8, 16], true)) throw new RuntimeException('Bitte 2, 4, 8 oder 16 Teams eintragen, eines pro Zeile.');
            foreach ($teams as $t) { if (mb_strlen($t) > 100) throw new RuntimeException('Teamnamen: höchstens 100 Zeichen.'); }
            if (!empty($_POST['zufall'])) shuffle($teams);
            db()->prepare('INSERT INTO kr_tournaments (owner_key, name) VALUES (?, ?)')->execute([$me, $name]);
            $newId = (int)db()->lastInsertId();
            $ins = db()->prepare('INSERT INTO kr_tournament_teams (tournament_id, seed, name) VALUES (?, ?, ?)');
            foreach ($teams as $i => $t) $ins->execute([$newId, $i + 1, $t]);
            tu_flash('Turnier angelegt.');
            header('Location: turnier.php?id=' . $newId);
            exit;
        }

        // Ab hier nur für den Besitzer
        $st = db()->prepare('SELECT * FROM kr_tournaments WHERE id = ? AND owner_key = ?');
        $st->execute([$tid, $me]);
        $tour = $st->fetch();
        if (!$tour) throw new RuntimeException('Turnier nicht gefunden oder nicht deins.');

        if ($action === 'start' && $tour['status'] === 'setup') {
            $teams = db()->prepare('SELECT id FROM kr_tournament_teams WHERE tournament_id = ? ORDER BY seed');
            $teams->execute([$tid]);
            $ids = array_column($teams->fetchAll(), 'id');
            $ins = db()->prepare('INSERT INTO kr_tournament_matches (tournament_id, round, slot, team_a, team_b) VALUES (?, 1, ?, ?, ?)');
            for ($i = 0; $i < count($ids) / 2; $i++) {
                $ins->execute([$tid, $i + 1, $ids[2 * $i], $ids[2 * $i + 1]]);
            }
            db()->prepare("UPDATE kr_tournaments SET status = 'laeuft' WHERE id = ?")->execute([$tid]);
            tu_flash('Turnier gestartet.');
        }
        elseif ($action === 'winner' && $tour['status'] === 'laeuft') {
            $mid = (int)($_POST['match'] ?? 0);
            $wid = (int)($_POST['winner'] ?? 0);
            $pa = $_POST['points_a'] === '' ? null : (int)$_POST['points_a'];
            $pb = $_POST['points_b'] === '' ? null : (int)$_POST['points_b'];
            $st = db()->prepare('SELECT * FROM kr_tournament_matches WHERE id = ? AND tournament_id = ?');
            $st->execute([$mid, $tid]);
            $m = $st->fetch();
            if (!$m) throw new RuntimeException('Paarung nicht gefunden.');
            if ($wid !== (int)$m['team_a'] && $wid !== (int)$m['team_b']) throw new RuntimeException('Der Sieger muss ein Team dieser Paarung sein.');
            // Keine Änderung mehr, wenn die nächste Runde schon läuft
            $nx = db()->prepare('SELECT COUNT(*) FROM kr_tournament_matches WHERE tournament_id = ? AND round = ?');
            $nx->execute([$tid, (int)$m['round'] + 1]);
            if ((int)$nx->fetchColumn() > 0) throw new RuntimeException('Die nächste Runde läuft schon, dieses Ergebnis ist festgeschrieben.');
            db()->prepare('UPDATE kr_tournament_matches SET winner_id = ?, points_a = ?, points_b = ? WHERE id = ?')
                ->execute([$wid, $pa, $pb, $mid]);
            // Ist die Runde komplett, startet die nächste mit den Siegern in Reihenfolge
            $open = db()->prepare('SELECT COUNT(*) FROM kr_tournament_matches WHERE tournament_id = ? AND round = ? AND winner_id IS NULL');
            $open->execute([$tid, (int)$m['round']]);
            if ((int)$open->fetchColumn() === 0) {
                $all = db()->prepare('SELECT * FROM kr_tournament_matches WHERE tournament_id = ? AND round = ? ORDER BY slot');
                $all->execute([$tid, (int)$m['round']]);
                $matches = $all->fetchAll();
                if (count($matches) === 1) {
                    db()->prepare("UPDATE kr_tournaments SET status = 'fertig' WHERE id = ?")->execute([$tid]);
                    tu_flash('Turnier beendet. Sieger: ' . tu_team_name((int)$matches[0]['winner_id']));
                } else {
                    $ins = db()->prepare('INSERT INTO kr_tournament_matches (tournament_id, round, slot, team_a, team_b) VALUES (?, ?, ?, ?, ?)');
                    $next = [];
                    foreach ($matches as $mm) $next[] = (int)$mm['winner_id'];
                    for ($i = 0; $i < count($next) / 2; $i++) {
                        $ins->execute([$tid, (int)$m['round'] + 1, $i + 1, $next[2 * $i], $next[2 * $i + 1]]);
                    }
                    tu_flash('Runde ' . ((int)$m['round'] + 1) . ' gestartet.');
                }
            } else {
                tu_flash('Ergebnis gespeichert.');
            }
        }
    } catch (Throwable $e) {
        tu_flash($e->getMessage());
    }
    header('Location: ' . $back);
    exit;
}

// Teamname über Id (für Meldungen)
function tu_team_name(int $id): string
{
    $st = db()->prepare('SELECT name FROM kr_tournament_teams WHERE id = ?');
    $st->execute([$id]);
    return (string)($st->fetchColumn() ?: '');
}

// Ansicht
$tour = null;
$teamName = [];
$matches = [];
if ($tid > 0) {
    $st = db()->prepare('SELECT * FROM kr_tournaments WHERE id = ?');
    $st->execute([$tid]);
    $tour = $st->fetch() ?: null;
    if ($tour) {
        $st = db()->prepare('SELECT id, name FROM kr_tournament_teams WHERE tournament_id = ?');
        $st->execute([$tid]);
        foreach ($st->fetchAll() as $r) $teamName[(int)$r['id']] = $r['name'];
        $st = db()->prepare('SELECT * FROM kr_tournament_matches WHERE tournament_id = ? ORDER BY round, slot');
        $st->execute([$tid]);
        $matches = $st->fetchAll();
    }
}
$isOwner = $tour && (string)$tour['owner_key'] === $me;
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="/icon.ico" type="image/x-icon">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Turnier – <?= tu_h(defined('APP_NAME') ? APP_NAME : 'KittysQuiz') ?></title>
    <style>
        body { margin: 0; padding: 22px; min-height: 100vh; font-family: system-ui, sans-serif; color: #fff;
            background: linear-gradient(160deg, #1d1b3a, #2c1046 60%, #14233b); }
        a { color: #9ff0ff; }
        .card { max-width: 760px; margin: 30px auto; background: rgba(255,255,255,.07); border-radius: 22px; padding: 26px; line-height: 1.5; }
        h1 { margin-top: 0; }
        h2 { color: #ffd23f; font-size: 19px; margin-top: 26px; }
        .muted { opacity: .7; font-size: 14px; }
        .flash { color: #9ff0ff; font-weight: bold; }
        input[type=text], input[type=number], textarea { width: 100%; padding: 10px; border-radius: 10px; border: none; font: inherit; background: #3b2a6b; color: #fff; box-sizing: border-box; margin-top: 6px; }
        textarea { min-height: 140px; }
        button, .btn { padding: 10px 16px; border: none; border-radius: 10px; background: #3ddbc4; color: #1d1b3a; font-weight: bold; cursor: pointer; margin-top: 10px; }
        button.grey { background: rgba(255,255,255,.12); color: #fff; }
        .match { background: rgba(255,255,255,.05); border-radius: 14px; padding: 14px; margin-top: 10px; }
        .match .row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-top: 6px; }
        .match input[type=number] { width: 90px; margin-top: 0; }
        .win { font-weight: bold; color: #ffd23f; }
        .vs { opacity: .6; }
    </style>
</head>
<body>
<div class="card">
    <p><a class="btn btn-ghost btn-small" href="/lobby.php">← Zur Lobby</a><?= $tour ? ' · <a href="/turnier.php">Alle Turniere</a>' : '' ?></p>
    <h1>Turnier</h1>
    <?php if ($flash): ?><p class="flash"><?= tu_h($flash) ?></p><?php endif; ?>

    <?php if (!$tid): ?>
        <h2>Neues Turnier</h2>
        <p class="muted">Ein Team pro Zeile. Es müssen 2, 4, 8 oder 16 Teams sein. Die Reihenfolge bestimmt die erste Runde: Team 1 gegen Team 2, Team 3 gegen Team 4 usw. Oder du mischst zufällig.</p>
        <form method="post">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="csrf" value="<?= tu_h($_SESSION['tu_csrf']) ?>">
            <label>Name<input type="text" name="name" maxlength="100" required></label>
            <label style="display:block;margin-top:12px;">Teams<textarea name="teams" required></textarea></label>
            <label style="display:block;margin-top:8px;"><input type="checkbox" name="zufall" value="1"> Reihenfolge zufällig mischen</label>
            <button type="submit">Turnier anlegen</button>
        </form>
    <?php elseif (!$tour): ?>
        <p>Dieses Turnier gibt es nicht.</p>
    <?php else: ?>
        <h2><?= tu_h($tour['name']) ?></h2>
        <p class="muted">Status: <?= tu_h($tour['status'] === 'setup' ? 'noch nicht gestartet' : ($tour['status'] === 'laeuft' ? 'läuft' : 'beendet')) ?></p>

        <?php if ($isOwner && $tour['status'] === 'setup'): ?>
            <form method="post">
                <input type="hidden" name="action" value="start">
                <input type="hidden" name="csrf" value="<?= tu_h($_SESSION['tu_csrf']) ?>">
                <p class="muted">Die Teams sind in der Reihenfolge gesetzt, in der sie angelegt wurden. Starten legt die erste Runde fest.</p>
                <button type="submit">Turnier starten</button>
            </form>
        <?php endif; ?>

        <?php
        $rounds = [];
        foreach ($matches as $m) $rounds[(int)$m['round']][] = $m;
        foreach ($rounds as $rn => $list): ?>
            <h2>Runde <?= (int)$rn ?></h2>
            <?php foreach ($list as $m):
                $a = (int)$m['team_a']; $b = (int)$m['team_b'];
                $done = $m['winner_id'] !== null;
                // Vorschlag: Team mit mehr Punkten, sonst keiner
                $sugg = null;
                if ($m['points_a'] !== null && $m['points_b'] !== null) $sugg = (int)$m['points_a'] >= (int)$m['points_b'] ? $a : $b;
                if ($done) $sugg = (int)$m['winner_id'];
            ?>
                <div class="match">
                    <div>
                        <span class="<?= $done && (int)$m['winner_id'] === $a ? 'win' : '' ?>"><?= tu_h($teamName[$a] ?? '') ?></span>
                        <span class="vs"> gegen </span>
                        <span class="<?= $done && (int)$m['winner_id'] === $b ? 'win' : '' ?>"><?= tu_h($teamName[$b] ?? '') ?></span>
                    </div>
                    <?php if ($isOwner && $tour['status'] === 'laeuft' && !$done): ?>
                        <form method="post">
                            <input type="hidden" name="action" value="winner">
                            <input type="hidden" name="csrf" value="<?= tu_h($_SESSION['tu_csrf']) ?>">
                            <input type="hidden" name="match" value="<?= (int)$m['id'] ?>">
                            <div class="tu-match" data-a="<?= $a ?>" data-b="<?= $b ?>">
                            <div class="row">
                                <label>Punkte <?= tu_h($teamName[$a] ?? '') ?> <input type="number" name="points_a" min="0"></label>
                                <label>Punkte <?= tu_h($teamName[$b] ?? '') ?> <input type="number" name="points_b" min="0"></label>
                            </div>
                            <p class="muted" style="margin:8px 0 0;">Sieger (Vorschlag: der mit mehr Punkten, du kannst ihn ändern):</p>
                            <div class="row">
                                <label><input type="radio" name="winner" value="<?= $a ?>" class="win-a"> <?= tu_h($teamName[$a] ?? '') ?></label>
                                <label><input type="radio" name="winner" value="<?= $b ?>" class="win-b"> <?= tu_h($teamName[$b] ?? '') ?></label>
                            </div>
                            </div>
                            <button type="submit">Ergebnis speichern</button>
                        </form>
                    <?php elseif ($done): ?>
                        <p class="muted" style="margin:6px 0 0;">Sieger: <?= tu_h($teamName[(int)$m['winner_id']] ?? '') ?></p>
                    <?php else: ?>
                        <p class="muted" style="margin:6px 0 0;">Noch offen.</p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<script>
// Vorschlag: sobald beide Punktzahlen stehen, den Sieger mit mehr Punkten vorauswählen (der Host kann ändern)
document.querySelectorAll('.tu-match').forEach(function (box) {
    const form = box.closest('form');
    const pa = form.querySelector('input[name="points_a"]');
    const pb = form.querySelector('input[name="points_b"]');
    const ra = form.querySelector('.win-a');
    const rb = form.querySelector('.win-b');
    function suggest() {
        if (pa.value === '' || pb.value === '') return;
        const a = parseInt(pa.value, 10), b = parseInt(pb.value, 10);
        if (a === b) return;
        if (a > b) ra.checked = true; else rb.checked = true;
    }
    pa.addEventListener('input', suggest);
    pb.addEventListener('input', suggest);
});
</script>
</body>
</html>
<!-- Version 1.0 -->
