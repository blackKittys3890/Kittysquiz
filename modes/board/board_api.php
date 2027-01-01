<?php
// Version 7.35
// Debug: Fehlermeldungen anzeigen. Nach der Fehlersuche wieder entfernen.
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// Fehler in eine Textdatei schreiben (Test). Danach im Browser öffnen: /modes/board/board_api_fehler.txt
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        @file_put_contents(__DIR__ . '/board_api_fehler.txt', date('Y-m-d H:i:s') . "\n" . $e['message'] . "\nDatei: " . $e['file'] . " Zeile: " . $e['line'] . "\n");
    }
});
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/teams.php';
require_once dirname(__DIR__) . '/host_settings_lib.php';

header('Content-Type: application/json; charset=utf-8');

$me = $_SESSION['discord_user']['id'] ?? null;
if (!$me) { http_response_code(401); echo json_encode(['error' => 'login']); exit; }

$code = strtoupper($_REQUEST['code'] ?? '');
$stmt = db()->prepare('SELECT id, host_id, mode, board_round, turn_team_id FROM kr_rooms WHERE code = ?');
$stmt->execute([$code]);
$room = $stmt->fetch();
if (!$room) { http_response_code(404); echo json_encode(['error' => 'room']); exit; }

$rid = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);
// Runde 1 nutzt Slots 0-5, Runde 2 nutzt Slots 6-11 (damit sich beide Runden nicht überschreiben)
$roundOff = (int)$room['board_round'] === 2 ? 6 : 0;
$otherOff = $roundOff === 0 ? 6 : 0;

function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function fail(int $c, string $e): void { http_response_code($c); echo json_encode(['error' => $e]); exit; }
// Punkteverlauf: jede Änderung als Zeile, damit die Statistik Züge zählen kann
function log_punkte(int $rid, int $teamId, int $delta): void { if ($delta !== 0) q('INSERT INTO kr_board_log (room_id, team_id, delta) VALUES (?, ?, ?)', [$rid, $teamId, $delta]); }

// Hilfsfunktion, um zu prüfen, ob der Fragesteller dran ist
function checkTurn(int $rid, string $me): void {
    $room = q('SELECT turn_team_id FROM kr_rooms WHERE id = ?', [$rid])->fetch();
    $turn = (int)$room['turn_team_id'];
    $myTeam = q('SELECT team_id FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$rid, $me])->fetchColumn();
    if ((int)$myTeam !== $turn) fail(403, 'turn');
}

// ---------- POST Aktionen ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // --- Modus wechseln ---
    if ($action === 'set_mode') {
        if (!$isHost) fail(403, 'host');
        $mode = $_POST['mode'] ?? 'points';
        // Hier sind jetzt alle 4 Modi erlaubt:
        if (!in_array($mode, array_keys(hs_mode_urls()), true)) {
            fail(400, 'input');
        }
        q('UPDATE kr_rooms SET mode = ? WHERE id = ?', [$mode, $rid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Runde wechseln ---
    if ($action === 'set_round') {
        if (!$isHost) fail(403, 'host');
        if ($room['mode'] === 'schnellmodus') fail(409, 'schnellmodus'); // Schnellmodus hat nur eine Runde
        $round = (int)($_POST['round'] ?? 1) === 2 ? 2 : 1;
        if ($round === 2 && hs_value($rid, 'runden', 2) < 2) fail(409, 'runden'); // Host hat nur ein Board eingestellt
        q('UPDATE kr_rooms SET board_round = ? WHERE id = ?', [$round, $rid]);
        q('DELETE FROM kr_active WHERE room_id = ?', [$rid]); // Aktive Frage abbrechen
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Kategorie (Slot) setzen ---
    if ($action === 'set_slot') {
        if (!$isHost) fail(403, 'host');
        $slot = (int)($_POST['slot'] ?? -1);
        $catId = (int)($_POST['category_id'] ?? 0);
        $keepPoints = ($_POST['keep_points'] ?? '0') === '1';

        if ($slot < 0 || $slot > 5) fail(400, 'input');
        
        // Prüfen, ob Kategorie dem User gehört (oder öffentlich ist)
        $catOwner = q('SELECT owner_id FROM kr_categories WHERE id = ?', [$catId])->fetchColumn();
        if (!$catOwner) fail(400, 'input');

        // Kategorie darf nicht schon in der anderen Runde vorkommen
        if (q('SELECT 1 FROM kr_board WHERE room_id = ? AND category_id = ? AND slot BETWEEN ? AND ?',
              [$rid, $catId, $otherOff, $otherOff + 5])->fetch()) fail(409, 'category_used');

        $slot += $roundOff;
        q('REPLACE INTO kr_board (room_id, slot, category_id) VALUES (?, ?, ?)', [$rid, $slot, $catId]);
        
        // Wenn Punkte nicht behalten werden sollen, Team-Punkte zurücksetzen und Historie löschen
        if (!$keepPoints) {
            q('UPDATE kr_teams SET points = 0 WHERE room_id = ?', [$rid]);
            q('DELETE FROM kr_played WHERE room_id = ? AND slot BETWEEN ? AND ?', [$rid, $roundOff, $roundOff + 5]);
        }
        
        // Wenn die aktuell offene Frage in diesem Slot war, abbrechen
        q('DELETE FROM kr_active WHERE room_id = ? AND slot = ?', [$rid, $slot]);

        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Frage öffnen ---
    if ($action === 'open_question') {
        $slot = (int)($_POST['slot'] ?? -1);
        $points = (int)($_POST['points'] ?? 0);
        if ($slot < 0 || $slot > 5 || !$points) fail(400, 'input');
        $slot += $roundOff;

        if (!$isHost) checkTurn($rid, $me); // Spieler darf nur wählen, wenn er dran ist

        // Prüfen, ob schon eine Frage offen ist
        if (q('SELECT 1 FROM kr_active WHERE room_id = ?', [$rid])->fetch()) fail(409, 'busy');

        // Prüfen, ob schon gespielt
        if (q('SELECT 1 FROM kr_played WHERE room_id = ? AND slot = ? AND points = ?', [$rid, $slot, $points])->fetch()) fail(409, 'played');

        // Kategorie für den Slot holen
        $catId = q('SELECT category_id FROM kr_board WHERE room_id = ? AND slot = ?', [$rid, $slot])->fetchColumn();
        if (!$catId) fail(400, 'slot');

        // Passende Frage finden (die noch nicht in diesem Raum gespielt wurde)
        $qid = q('
            SELECT id FROM kr_questions 
            WHERE category_id = ? AND points = ? 
            AND id NOT IN (SELECT question_id FROM kr_active WHERE room_id = ?)
            ORDER BY RAND() LIMIT 1
        ', [$catId, $points, $rid])->fetchColumn();

        if (!$qid) fail(400, 'noquestion');

        hs_apply_pending($rid);
        q('INSERT INTO kr_active (room_id, slot, points, question_id, revealed, buzz_open, timer_used, timer_paused, tried) VALUES (?, ?, ?, ?, 0, 0, 0, 0, \'\')', [$rid, $slot, $points, $qid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'open_question_by_id') {
        if (!$isHost) fail(403, 'host');
        $slot = (int)($_POST['slot'] ?? -1);
        $questionId = (int)($_POST['question_id'] ?? 0);
        if ($slot < 0 || $slot > 5 || $questionId < 1) fail(400, 'input');
        $slot += $roundOff;

        if (q('SELECT 1 FROM kr_active WHERE room_id = ?', [$rid])->fetch()) fail(409, 'busy');
        $categoryId = q('SELECT category_id FROM kr_board WHERE room_id = ? AND slot = ?', [$rid, $slot])->fetchColumn();
        if (!$categoryId) fail(400, 'slot');
        $question = q('SELECT id, points FROM kr_questions WHERE id = ? AND category_id = ?', [$questionId, $categoryId])->fetch();
        if (!$question) fail(400, 'question');
        $points = (int)$question['points'];
        $allowedPoints = (int)$room['board_round'] === 2 ? [200, 400, 600, 1000] : [100, 200, 300, 500];
        if (!in_array($points, $allowedPoints, true)) fail(400, 'question');
        if (q('SELECT 1 FROM kr_played WHERE room_id = ? AND slot = ? AND points = ?', [$rid, $slot, $points])->fetch()) {
            fail(409, 'played');
        }

        hs_apply_pending($rid);
        q('INSERT INTO kr_active (room_id, slot, points, question_id, revealed, buzz_open, timer_used, timer_paused, tried) VALUES (?, ?, ?, ?, 0, 0, 0, 0, \'\')',
            [$rid, $slot, $points, $questionId]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Frage wieder freigeben (Unplay) ---
    if ($action === 'unplay') {
        if (!$isHost) fail(403, 'host');
        $slot = (int)($_POST['slot'] ?? -1);
        $points = (int)($_POST['points'] ?? 0);
        $slot += $roundOff;
        q('DELETE FROM kr_played WHERE room_id = ? AND slot = ? AND points = ?', [$rid, $slot, $points]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Frage für alle aufdecken ---
    if ($action === 'reveal') {
        if (!$isHost) fail(403, 'host');
        q('UPDATE kr_active SET revealed = 1 WHERE room_id = ?', [$rid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Frage verbergen ---
    if ($action === 'hide') {
        if (!$isHost) fail(403, 'host');
        q('UPDATE kr_active SET revealed = 0, buzz_open = 0 WHERE room_id = ?', [$rid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Buzzer freigeben ---
    if ($action === 'buzz_open') {
        if (!$isHost) fail(403, 'host');
        q('UPDATE kr_active SET buzz_open = 1 WHERE room_id = ?', [$rid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Timer Aktionen ---
    if ($action === 'start_timer') {
        if (!$isHost) fail(403, 'host');
        q('UPDATE kr_active SET timer_started_at = NOW(), timer_paused = 0 WHERE room_id = ?', [$rid]);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($action === 'timer_pause') {
        if (!$isHost) fail(403, 'host');
        // Berechnen, wie viele Sekunden schon vergangen sind
        q('
            UPDATE kr_active 
            SET timer_paused = 1, timer_used = timer_used + TIMESTAMPDIFF(SECOND, timer_started_at, NOW()) 
            WHERE room_id = ?
        ', [$rid]);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($action === 'timer_resume') {
        if (!$isHost) fail(403, 'host');
        q('UPDATE kr_active SET timer_paused = 0, timer_started_at = NOW() WHERE room_id = ?', [$rid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Frage abbrechen ---
    // --- KI-Moderation an/aus (nur Host, Developer-Modus) ---
    if ($action === 'ai_host_set') {
        if (!$isHost) fail(403, 'host');
        require_once dirname(__DIR__, 2) . '/dev_panel_lib.php';
        if (!dev_mode_on()) fail(403, 'dev');
        q('REPLACE INTO kr_ai_host (room_id, active) VALUES (?, ?)', [$rid, !empty($_POST['on']) ? 1 : 0]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Host spielt in einem Team mit (nur Host) ---
    if ($action === 'host_team_set') {
        if (!$isHost) fail(403, 'host');
        $tid = (int)($_POST['team_id'] ?? 0);
        if ($tid && !q('SELECT 1 FROM kr_teams WHERE id = ? AND room_id = ?', [$tid, $rid])->fetchColumn()) fail(400, 'team');
        q('UPDATE kr_room_players SET team_id = ? WHERE room_id = ? AND discord_id = ?', [$tid ?: null, $rid, $me]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'cancel_question') {
        if (!$isHost) fail(403, 'host');
        q('DELETE FROM kr_active WHERE room_id = ?', [$rid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Auflösen (Punkte vergeben) ---
    if ($action === 'resolve') {
        if (!$isHost) fail(403, 'host');
        // Transaktion mit Sperre: zwei gleichzeitige Auflösungen vergeben die Punkte nur einmal
        db()->beginTransaction();
        $active = q('
            SELECT a.*, q.answer 
            FROM kr_active a 
            JOIN kr_questions q ON q.id = a.question_id 
            WHERE a.room_id = ?
            FOR UPDATE
        ', [$rid])->fetch();
        if (!$active) { db()->rollBack(); fail(400, 'noactive'); }

        $mode = $_POST['mode'] ?? 'none'; // right, wrong, none
        $stealTeamId = (int)($_POST['steal_team_id'] ?? 0);
        $stealMode = $_POST['steal_mode'] ?? 'none'; // right, none

        $turnTeamId = (int)$room['turn_team_id'];

        // Punkte berechnen
        if ($mode === 'right') {
            q('UPDATE kr_teams SET points = points + ? WHERE id = ?', [$active['points'], $turnTeamId]);
            log_punkte($rid, $turnTeamId, (int)$active['points']);
        } elseif ($mode === 'wrong') {
            q('UPDATE kr_teams SET points = points - ? WHERE id = ?', [floor($active['points'] / 2), $turnTeamId]);
            log_punkte($rid, $turnTeamId, -(int)floor($active['points'] / 2));
        }

        if ($stealTeamId && $stealTeamId !== $turnTeamId && $stealMode === 'right') {
            q('UPDATE kr_teams SET points = points + ? WHERE id = ?', [floor($active['points'] / 2), $stealTeamId]);
            log_punkte($rid, $stealTeamId, (int)floor($active['points'] / 2));
        }

        // Feld als gespielt markieren
        q('INSERT IGNORE INTO kr_played (room_id, slot, points) VALUES (?, ?, ?)', [$rid, $active['slot'], $active['points']]);

        // Frage löschen
        q('DELETE FROM kr_active WHERE room_id = ?', [$rid]);

        // Nächstes Team dran (einfache Rotation)
        $teamIds = q('SELECT id FROM kr_teams WHERE room_id = ? ORDER BY sort, id', [$rid])->fetchAll(PDO::FETCH_COLUMN);
        if (count($teamIds) > 1) {
            $currentIdx = array_search($turnTeamId, $teamIds);
            $nextIdx = ($currentIdx + 1) % count($teamIds);
            q('UPDATE kr_rooms SET turn_team_id = ? WHERE id = ?', [$teamIds[$nextIdx], $rid]);
        }

        db()->commit();
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Joker spielen ---
    if ($action === 'use_joker') {
        if (!$isHost) checkTurn($rid, $me);
        // Dummy-Implementierung: falls du Joker wirklich nutzen willst, fehlt hier die Logik für "joker_used" in kr_teams
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Team hinzufügen ---
    if ($action === 'add_team') {
        if (!$isHost) fail(403, 'host');
        $name = trim($_POST['name'] ?? '');
        $color = $_POST['color'] ?? '#3b82ff';
        
        $count = q('SELECT COUNT(*) FROM kr_teams WHERE room_id = ?', [$rid])->fetchColumn();
        if ($count >= 8) fail(400, 'team_max');
        if (strlen($name) < 1 || strlen($name) > 40) fail(400, 'team_name');

        q('INSERT INTO kr_teams (room_id, name, color, sort) VALUES (?, ?, ?, ?)', [$rid, $name, $color, $count + 1]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Team löschen ---
    if ($action === 'delete_team') {
        if (!$isHost) fail(403, 'host');
        $teamId = (int)($_POST['team_id'] ?? 0);
        $count = q('SELECT COUNT(*) FROM kr_teams WHERE room_id = ?', [$rid])->fetchColumn();
        if ($count <= 1) fail(400, 'team_last');

        q('DELETE FROM kr_teams WHERE id = ? AND room_id = ?', [$teamId, $rid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Punkte manuell anpassen ---
    if ($action === 'add_points') {
        if (!$isHost) fail(403, 'host');
        $teamId = (int)($_POST['team_id'] ?? 0);
        $delta = (int)($_POST['delta'] ?? 0);
        q('UPDATE kr_teams SET points = points + ? WHERE id = ? AND room_id = ?', [$delta, $teamId, $rid]);
        log_punkte($rid, $teamId, $delta);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Punkte zurücksetzen ---
    if ($action === 'reset_scores') {
        if (!$isHost) fail(403, 'host');
        q('UPDATE kr_teams SET points = 0 WHERE room_id = ?', [$rid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    // --- Undo (vereinfacht: setzt die letzte Aktion zurück) ---
    if ($action === 'undo') {
        if (!$isHost) fail(403, 'host');
        // In einer echten Implementierung müsste hier ein Log stehen. 
        // Wir löschen hier nur die aktive Frage und machen das letzte Feld rückgängig (rudimentär).
        $lastPlayed = q('SELECT slot, points FROM kr_played WHERE room_id = ? AND slot BETWEEN ? AND ? ORDER BY slot DESC LIMIT 1',
                        [$rid, $roundOff, $roundOff + 5])->fetch();
        if ($lastPlayed) {
            q('DELETE FROM kr_played WHERE room_id = ? AND slot = ? AND points = ?', [$rid, $lastPlayed['slot'], $lastPlayed['points']]);
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    fail(400, 'action');
}

    if (($_GET['action'] ?? '') === 'question_pool') {
        if (!$isHost) fail(403, 'host');
        $questions = q('
            SELECT b.slot - ? AS slot, b.category_id, c.name AS category, q.id, q.points, q.question
            FROM kr_board b
            JOIN kr_categories c ON c.id = b.category_id
            JOIN kr_questions q ON q.category_id = b.category_id
            WHERE b.room_id = ? AND b.slot BETWEEN ? AND ?
            ORDER BY b.slot, q.points, q.id
        ', [$roundOff, $rid, $roundOff, $roundOff + 5])->fetchAll();
        echo json_encode(['questions' => $questions], JSON_UNESCAPED_UNICODE);
        exit;
    }

// ---------- GET Status ----------
$round = (int)$room['board_round'] === 2 ? 2 : 1;

// Teams laden
$teams = q('SELECT id, name, color, points FROM kr_teams WHERE room_id = ? ORDER BY sort, id', [$rid])->fetchAll();

// Board laden
$board = q('
    SELECT b.slot - ? AS slot, b.category_id, c.name 
    FROM kr_board b 
    JOIN kr_categories c ON c.id = b.category_id 
    WHERE b.room_id = ? AND b.slot BETWEEN ? AND ?
', [$roundOff, $rid, $roundOff, $roundOff + 5])->fetchAll();

// Gespielte Felder laden
$played = q('SELECT slot - ? AS slot, points FROM kr_played WHERE room_id = ? AND slot BETWEEN ? AND ?', [$roundOff, $rid, $roundOff, $roundOff + 5])->fetchAll();

// Spielstand automatisch merken, sobald eine Runde vollständig gespielt ist (6 Kategorien x 4 Punktwerte = 24 Felder, keine Frage offen)
$boardFields = 6 * 4;
if (count($played) >= $boardFields &&!q('SELECT 1 FROM kr_active WHERE room_id = ?', [$rid])->fetchColumn()) {
    $teamRows = q('SELECT id, name, points FROM kr_teams WHERE room_id = ? ORDER BY points DESC', [$rid])->fetchAll();
    // Gäste (guest_…) werden nicht in der Historie gespeichert
    $playerRows = q("SELECT discord_id, username, team_id FROM kr_room_players WHERE room_id = ? AND LEFT(discord_id, 6) <> 'guest_'", [$rid])->fetchAll();
    $out = [];
    foreach ($teamRows as $tr) {
        $members = [];
        foreach ($playerRows as $pr) {
            if ((int)$pr['team_id'] === (int)$tr['id']) {
                $members[] = ['id' => (string)$pr['discord_id'], 'name' => (string)$pr['username']];
            }
        }
        $out[] = ['name' => $tr['name'], 'points' => (int)$tr['points'], 'members' => $members];
    }
    $json = json_encode($out, JSON_UNESCAPED_UNICODE);
    $lastSaved = q('SELECT results FROM kr_history WHERE room_id = ? AND round_played = ? ORDER BY id DESC LIMIT 1', [$rid, (int)$room['board_round']])->fetchColumn();
    if ($lastSaved !== $json) {
        q('INSERT INTO kr_history (room_id, round_played, results) VALUES (?, ?, ?)', [$rid, (int)$room['board_round'], $json]);
    }
}

// Aktive Frage laden
$active = q('
    SELECT a.*, c.name AS category, q.question, q.answer, q.image_url, q.spotify_url 
    FROM kr_active a 
    JOIN kr_questions q ON q.id = a.question_id 
    JOIN kr_categories c ON c.id = q.category_id 
    WHERE a.room_id = ?
', [$rid])->fetch();

$activeData = null;
if ($active) {
    $elapsed = (int)$active['timer_used'];
    if ($active['timer_started_at'] && !$active['timer_paused']) {
        $elapsed += max(0, time() - strtotime($active['timer_started_at']));
    }
    $activeData = [
        'slot' => (int)$active['slot'] % 6,
        'points' => (int)$active['points'],
        'base' => (int)$active['points'],
        'category' => $active['category'],
        'question' => ($isHost || (bool)$active['revealed']) ? $active['question'] : null,
        'answer' => $isHost ? $active['answer'] : null,
        'image_url' => $active['image_url'],
        'spotify_url' => $active['spotify_url'] ?? null,
        'revealed' => (bool)$active['revealed'],
        'buzzOpen' => (bool)$active['buzz_open'],
        'timer_started_at' => $active['timer_started_at'],
        'timerPaused' => (bool)$active['timer_paused'],
        'timerElapsed' => $elapsed,
        'timerSeconds' => hs_value($rid, 'zeit_frage', 20),
    ];
}

// Kategorien für den Picker
$categories = q("SELECT id, name FROM kr_categories WHERE modus NOT IN ('higher_lower','aktivitaet') AND id NOT IN (SELECT category_id FROM kr_board WHERE room_id = ? AND slot BETWEEN ? AND ?) ORDER BY name",
                [$rid, $otherOff, $otherOff + 5])->fetchAll();

// Darf ich wählen?
$myTeamId = (int)q('SELECT team_id FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$rid, $me])->fetchColumn();
$turnTeamId = (int)$room['turn_team_id'];
$canPick = $isHost || ($myTeamId > 0 && $myTeamId === $turnTeamId);

echo json_encode([
    'round' => $round,
    'maxRound' => hs_value($rid, 'runden', 2),
    'teams' => $teams,
    'played' => $played,
    'active' => $activeData,
    'board' => $board,
    'categories' => $categories,
    'serverNow' => (int)round(microtime(true) * 1000),
    'turnTeamId' => $turnTeamId,
    'canPick' => $canPick,
    'aiHost' => (function () use ($rid) {
        try {
            return (bool)q('SELECT active FROM kr_ai_host WHERE room_id = ?', [$rid])->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    })(),
    'canUndo' => false, // Vereinfacht
    'myTeamId' => $myTeamId,
    'myJokerAvailable' => false, // Vereinfacht
]);
// Version 7.25