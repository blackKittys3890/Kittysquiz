<?php
// Status und Aktionen für Last Man Standing.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__) . '/board/teams.php';
require_once __DIR__ . '/lms_lib.php';

header('Content-Type: application/json; charset=utf-8');

$user = $_SESSION['discord_user'] ?? null;
if (!$user) lms_fail(403, 'login');
$me = (string)$user['id'];
$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = lms_q('SELECT id, host_id, mode FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) lms_fail(404, 'room');
if ((string)$room['mode'] !== 'last_man_standing') lms_fail(409, 'mode_changed');

$roomId = (int)$room['id'];
$hostId = (string)$room['host_id'];
$isHost = kr_room_is_host($roomId, $me, $hostId);
$member = lms_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$isHost && !$member) lms_fail(403, 'not_member');

lms_schema();
lms_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
ensureTeams($roomId);
$game = lms_game($roomId);
$action = (string)($_REQUEST['action'] ?? 'state');

if ($action !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') lms_fail(405, 'post');

if ($action === 'start') {
    if (!$isHost) lms_fail(403, 'host_only');

    db()->beginTransaction();
    $game = lms_q('SELECT * FROM kr_lms_game WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    if (!in_array($game['phase'], ['idle', 'finished'], true)) lms_fail(409, 'running');

    $categoryId = (int)($_POST['category_id'] ?? 0);
    $category = lms_q("SELECT id FROM kr_categories
        WHERE id = ? AND modus = 'last_man_standing' AND (owner_id = ? OR geteilt = 1)",
        [$categoryId, $hostId])->fetchColumn();
    if (!$category) lms_fail(400, 'category');
    if ((int)lms_q('SELECT COUNT(*) FROM kr_questions WHERE category_id = ?', [$categoryId])->fetchColumn() < 1) {
        lms_fail(400, 'no_terms');
    }
    $teams = lms_q("SELECT t.id
        FROM kr_teams t
        JOIN kr_room_players p ON p.room_id = t.room_id AND p.team_id = t.id
            AND p.last_seen > NOW() - INTERVAL 30 SECOND
        WHERE t.room_id = ?
        GROUP BY t.id
        ORDER BY MIN(t.sort), t.id", [$roomId])->fetchAll(PDO::FETCH_COLUMN);
    $teamIds = array_map('intval', $teams);
    if (count($teamIds) < 2) lms_fail(400, 'teams');

    lms_q('DELETE FROM kr_lms_turns WHERE room_id = ?', [$roomId]);
    lms_q('DELETE FROM kr_lms_teams WHERE room_id = ?', [$roomId]);
    $insertTeam = db()->prepare('INSERT INTO kr_lms_teams (room_id, team_id, hearts, turn_order) VALUES (?, ?, 2, ?)');
    foreach ($teamIds as $index => $teamId) $insertTeam->execute([$roomId, $teamId, $index]);
    lms_q("UPDATE kr_lms_game SET phase = 'playing', category_id = ?, current_team_id = ?,
        turn_no = 1, last_team_id = NULL, last_answer = NULL, last_correct = NULL,
        last_image_url = NULL, winner_team_id = NULL WHERE room_id = ?",
        [$categoryId, $teamIds[0], $roomId]);
    db()->commit();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'mark') {
    if (!$isHost) lms_fail(403, 'host_only');
    $answer = trim((string)($_POST['answer'] ?? ''));
    if ($answer === '' || mb_strlen($answer, 'UTF-8') > 200) lms_fail(400, 'answer');
    $correct = (string)($_POST['correct'] ?? '') === '1';

    db()->beginTransaction();
    $game = lms_q('SELECT * FROM kr_lms_game WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    if ($game['phase'] !== 'playing' || empty($game['current_team_id'])) lms_fail(409, 'no_turn');
    if ((int)($_POST['turn_no'] ?? 0) !== (int)$game['turn_no']
        || (int)($_POST['team_id'] ?? 0) !== (int)$game['current_team_id']) {
        lms_fail(409, 'stale_turn');
    }
    $teamId = (int)$game['current_team_id'];
    $team = lms_q('SELECT hearts FROM kr_lms_teams WHERE room_id = ? AND team_id = ? FOR UPDATE', [$roomId, $teamId])->fetch();
    if (!$team || (int)$team['hearts'] <= 0) lms_fail(409, 'team_out');

    $item = $correct ? lms_find_term((int)$game['category_id'], $answer) : null;
    $imageUrl = $item && $item['image_url'] !== '' ? $item['image_url'] : null;
    $turnNo = (int)$game['turn_no'];
    lms_q('INSERT INTO kr_lms_turns (room_id, turn_no, team_id, answer, correct, item_id, image_url)
        VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$roomId, $turnNo, $teamId, $answer, $correct ? 1 : 0, $item['id'] ?? null, $imageUrl]);

    if (!$correct) {
        lms_q('UPDATE kr_lms_teams SET hearts = GREATEST(hearts - 2, 0) WHERE room_id = ? AND team_id = ?', [$roomId, $teamId]);
    }

    $alive = lms_q('SELECT team_id FROM kr_lms_teams WHERE room_id = ? AND hearts > 0 ORDER BY team_id', [$roomId])->fetchAll(PDO::FETCH_COLUMN);
    $allTeams = lms_q('SELECT team_id FROM kr_lms_teams WHERE room_id = ? ORDER BY turn_order, team_id', [$roomId])->fetchAll(PDO::FETCH_COLUMN);
    $alive = array_map('intval', $alive);
    $allTeams = array_map('intval', $allTeams);
    $winnerId = count($alive) === 1 ? $alive[0] : null;
    $nextId = $winnerId;
    if ($winnerId === null) {
        $currentIndex = array_search($teamId, $allTeams, true);
        for ($offset = 1; $offset <= count($allTeams); $offset++) {
            $candidate = $allTeams[(($currentIndex === false ? 0 : $currentIndex) + $offset) % count($allTeams)];
            if (in_array($candidate, $alive, true)) {
                $nextId = $candidate;
                break;
            }
        }
    }

    lms_q('UPDATE kr_lms_game SET phase = ?, current_team_id = ?, turn_no = ?,
        last_team_id = ?, last_answer = ?, last_correct = ?, last_image_url = ?, winner_team_id = ?
        WHERE room_id = ?',
        [$winnerId === null ? 'playing' : 'finished', $nextId, $turnNo + 1,
         $teamId, $answer, $correct ? 1 : 0, $imageUrl, $winnerId, $roomId]);
    db()->commit();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'reset') {
    if (!$isHost) lms_fail(403, 'host_only');
    db()->beginTransaction();
    lms_q('DELETE FROM kr_lms_turns WHERE room_id = ?', [$roomId]);
    lms_q('DELETE FROM kr_lms_teams WHERE room_id = ?', [$roomId]);
    lms_q("UPDATE kr_lms_game SET phase = 'idle', category_id = NULL, current_team_id = NULL,
        turn_no = 0, last_team_id = NULL, last_answer = NULL, last_correct = NULL,
        last_image_url = NULL, winner_team_id = NULL WHERE room_id = ?", [$roomId]);
    db()->commit();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action !== 'state') lms_fail(400, 'action');

$game = lms_game($roomId);
$teams = lms_q('SELECT t.id, t.name, t.color, COUNT(p.discord_id) AS members,
        s.hearts
    FROM kr_teams t
    LEFT JOIN kr_room_players p ON p.room_id = t.room_id AND p.team_id = t.id
        AND p.last_seen > NOW() - INTERVAL 30 SECOND
    LEFT JOIN kr_lms_teams s ON s.room_id = t.room_id AND s.team_id = t.id
    WHERE t.room_id = ?
    GROUP BY t.id, t.name, t.color, t.sort, s.hearts
    ORDER BY t.sort, t.id', [$roomId])->fetchAll();
$teamRows = [];
foreach ($teams as $team) {
    $teamRows[] = [
        'id' => (int)$team['id'],
        'name' => (string)$team['name'],
        'color' => (string)$team['color'],
        'members' => (int)$team['members'],
        'hearts' => $team['hearts'] === null ? null : (int)$team['hearts'],
        'is_current' => (int)$team['id'] === (int)$game['current_team_id'],
    ];
}

$players = lms_q('SELECT discord_id, username, team_id FROM kr_room_players
    WHERE room_id = ? AND last_seen > NOW() - INTERVAL 30 SECOND ORDER BY joined_at, username', [$roomId])->fetchAll();
$playerRows = [];
foreach ($players as $player) {
    $playerRows[] = [
        'id' => (string)$player['discord_id'],
        'name' => (string)$player['username'],
        'team_id' => $player['team_id'] === null ? null : (int)$player['team_id'],
        'is_host' => (string)$player['discord_id'] === $hostId,
    ];
}

$categoryName = null;
if (!empty($game['category_id'])) {
    $categoryName = lms_q('SELECT name FROM kr_categories WHERE id = ?', [(int)$game['category_id']])->fetchColumn() ?: null;
}
$lastTeamName = null;
if (!empty($game['last_team_id'])) {
    $lastTeamName = lms_q('SELECT name FROM kr_teams WHERE id = ? AND room_id = ?', [(int)$game['last_team_id'], $roomId])->fetchColumn() ?: null;
}
$winnerName = null;
if (!empty($game['winner_team_id'])) {
    $winnerName = lms_q('SELECT name FROM kr_teams WHERE id = ? AND room_id = ?', [(int)$game['winner_team_id'], $roomId])->fetchColumn() ?: null;
}

$categories = [];
if ($isHost) {
    $categories = lms_q("SELECT c.id, c.name, COUNT(q.id) AS terms
        FROM kr_categories c
        LEFT JOIN kr_questions q ON q.category_id = c.id
        WHERE c.modus = 'last_man_standing' AND (c.owner_id = ? OR c.geteilt = 1)
        GROUP BY c.id, c.name ORDER BY c.name", [$hostId])->fetchAll();
}

echo json_encode([
    'ok' => true,
    'is_host' => $isHost,
    'phase' => (string)$game['phase'],
    'category' => $categoryName,
    'current_team_id' => $game['current_team_id'] === null ? null : (int)$game['current_team_id'],
    'turn_no' => (int)$game['turn_no'],
    'teams' => $teamRows,
    'players' => $playerRows,
    'categories' => $categories,
    'last' => $game['last_answer'] === null ? null : [
        'team' => $lastTeamName,
        'answer' => (string)$game['last_answer'],
        'correct' => (bool)$game['last_correct'],
        'image_url' => $game['last_image_url'] ? (string)$game['last_image_url'] : null,
    ],
    'winner' => $winnerName,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
