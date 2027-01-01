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
$round = lms_round_state($roomId, $game);
$action = (string)($_REQUEST['action'] ?? 'state');

if ($action !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') lms_fail(405, 'post');

if ($action === 'assign_team') {
    if (!$isHost) lms_fail(403, 'host_only');

    $targetId = trim((string)($_POST['discord_id'] ?? ''));
    $teamId = filter_var($_POST['team_id'] ?? null, FILTER_VALIDATE_INT);
    if ($targetId === '' || $targetId === $hostId) lms_fail(400, 'player');
    if ($teamId === false || $teamId < 0) lms_fail(400, 'team');
    if ($teamId !== 0 && !in_array($teamId, teamIds($roomId), true)) lms_fail(400, 'team');

    db()->beginTransaction();
    $lockedGame = lms_q('SELECT phase FROM kr_lms_game WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    if (!$lockedGame || $lockedGame['phase'] === 'playing') {
        db()->rollBack();
        lms_fail(409, 'running');
    }
    $isMember = lms_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?',
        [$roomId, $targetId])->fetchColumn();
    if (!$isMember) {
        db()->rollBack();
        lms_fail(404, 'player');
    }
    lms_q('UPDATE kr_room_players SET team_id = ? WHERE room_id = ? AND discord_id = ?',
        [$teamId ?: null, $roomId, $targetId]);
    db()->commit();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'start') {
    if (!$isHost) lms_fail(403, 'host_only');

    $scope = (string)($_POST['scope'] ?? 'team');
    $hearts = filter_var($_POST['hearts_per_entity'] ?? null, FILTER_VALIDATE_INT);
    if (!in_array($scope, ['team', 'player'], true) || $hearts === false || $hearts < 1 || $hearts > 100) {
        lms_fail(400, 'settings');
    }

    db()->beginTransaction();
    $game = lms_q('SELECT * FROM kr_lms_game WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    $round = lms_q('SELECT * FROM kr_lms_round_state WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    if (!in_array($game['phase'], ['idle', 'finished'], true)) lms_fail(409, 'running');

    $categoryId = (int)($_POST['category_id'] ?? 0);
    $category = lms_q("SELECT id FROM kr_categories
        WHERE id = ? AND modus = 'last_man_standing' AND (owner_id = ? OR geteilt = 1)",
        [$categoryId, $hostId])->fetchColumn();
    if (!$category) lms_fail(400, 'category');
    if ((int)lms_q('SELECT COUNT(*) FROM kr_questions WHERE category_id = ?', [$categoryId])->fetchColumn() < 1) {
        lms_fail(400, 'no_terms');
    }

    if ($scope === 'team') {
        $participants = lms_q('SELECT t.id, t.name, t.color, COUNT(DISTINCT p.discord_id) AS members
            FROM kr_teams t
            JOIN kr_room_players p ON p.room_id = t.room_id AND p.team_id = t.id
                AND p.discord_id <> ? AND p.last_seen > NOW() - INTERVAL 30 SECOND
            WHERE t.room_id = ?
            GROUP BY t.id, t.name, t.color, t.sort
            ORDER BY t.sort, t.id', [$hostId, $roomId])->fetchAll();
    } else {
        $participants = lms_q('SELECT discord_id AS id, username AS name, team_id
            FROM kr_room_players
            WHERE room_id = ? AND discord_id <> ? AND last_seen > NOW() - INTERVAL 30 SECOND
            ORDER BY joined_at, username', [$roomId, $hostId])->fetchAll();
    }
    if (count($participants) < 2) lms_fail(400, $scope === 'team' ? 'teams' : 'players');

    lms_q('DELETE FROM kr_lms_turns WHERE room_id = ?', [$roomId]);
    lms_q('DELETE FROM kr_lms_teams WHERE room_id = ?', [$roomId]);
    lms_q('DELETE FROM kr_lms_round_entities WHERE room_id = ?', [$roomId]);
    $insertEntry = db()->prepare('INSERT INTO kr_lms_round_entities
        (room_id, scope, entity_id, team_id, display_name, hearts, turn_order)
        VALUES (?, ?, ?, ?, ?, ?, ?)');
    $insertScore = db()->prepare('INSERT INTO kr_lms_scores
        (room_id, scope, entity_id, display_name, total_points)
        VALUES (?, ?, ?, ?, 0)
        ON DUPLICATE KEY UPDATE display_name = VALUES(display_name)');
    $insertLegacyTeam = db()->prepare('INSERT INTO kr_lms_teams (room_id, team_id, hearts, turn_order) VALUES (?, ?, ?, ?)');
    $entityIds = [];
    foreach ($participants as $index => $participant) {
        $entityId = (string)$participant['id'];
        $teamId = $scope === 'team' ? (int)$participant['id'] : (isset($participant['team_id']) ? (int)$participant['team_id'] : null);
        $name = (string)$participant['name'];
        $insertEntry->execute([$roomId, $scope, $entityId, $teamId ?: null, $name, $hearts, $index]);
        $insertScore->execute([$roomId, $scope, $entityId, $name]);
        if ($scope === 'team') {
            $insertLegacyTeam->execute([$roomId, $teamId, $hearts, $index]);
        }
        $entityIds[] = $entityId;
    }

    $initialTeamId = $scope === 'team' ? (int)$entityIds[0] : null;
    lms_q('UPDATE kr_lms_round_state SET scope = ?, hearts_per_entity = ?, current_entity_id = ?,
        last_entity_id = NULL, winner_entity_id = NULL, round_entity_count = ?, next_zero_order = 1,
        scored_at = NULL WHERE room_id = ?',
        [$scope, $hearts, $entityIds[0], count($entityIds), $roomId]);
    lms_q("UPDATE kr_lms_game SET phase = 'playing', category_id = ?, current_team_id = ?,
        turn_no = 1, last_team_id = NULL, last_answer = NULL, last_correct = NULL,
        last_image_url = NULL, winner_team_id = NULL WHERE room_id = ?",
        [$categoryId, $initialTeamId, $roomId]);
    db()->commit();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'mark') {
    if (!$isHost) lms_fail(403, 'host_only');
    $answer = trim((string)($_POST['answer'] ?? ''));
    $correct = (string)($_POST['correct'] ?? '') === '1';
    if (!$correct && ($answer === '' || mb_strlen($answer, 'UTF-8') > 200)) lms_fail(400, 'answer');

    db()->beginTransaction();
    $game = lms_q('SELECT * FROM kr_lms_game WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    $round = lms_q('SELECT * FROM kr_lms_round_state WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    if ($game['phase'] !== 'playing' || empty($round['current_entity_id'])) lms_fail(409, 'no_turn');
    $entityId = (string)$round['current_entity_id'];
    if ((int)($_POST['turn_no'] ?? 0) !== (int)$game['turn_no']
        || (string)($_POST['entity_id'] ?? '') !== $entityId) {
        lms_fail(409, 'stale_turn');
    }
    $entity = lms_q('SELECT * FROM kr_lms_round_entities
        WHERE room_id = ? AND scope = ? AND entity_id = ? FOR UPDATE',
        [$roomId, $round['scope'], $entityId])->fetch();
    if (!$entity || (int)$entity['hearts'] <= 0) lms_fail(409, 'entity_out');

    $item = null;
    if ($correct) {
        $itemId = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
        $item = $itemId
            ? lms_q('SELECT id, question, image_url FROM kr_questions WHERE id = ? AND category_id = ?',
                [$itemId, (int)$game['category_id']])->fetch()
            : lms_find_term((int)$game['category_id'], $answer);
    }
    if ($correct && !$item) lms_fail(400, 'solution');
    if ($correct) $answer = (string)$item['question'];
    if (mb_strlen($answer, 'UTF-8') > 200) lms_fail(400, 'answer');
    if ($correct && lms_q('SELECT 1 FROM kr_lms_turns WHERE room_id = ? AND item_id = ? AND correct = 1',
        [$roomId, $item['id']])->fetchColumn()) {
        lms_fail(409, 'term_used');
    }
    $imageUrl = $item && $item['image_url'] !== '' ? $item['image_url'] : null;
    $turnNo = (int)$game['turn_no'];
    $teamIdForLog = $entity['team_id'] === null ? 0 : (int)$entity['team_id'];
    lms_q('INSERT INTO kr_lms_turns (room_id, turn_no, team_id, participant_id, answer, correct, item_id, image_url)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$roomId, $turnNo, $teamIdForLog, $entityId, $answer, $correct ? 1 : 0, $item['id'] ?? null, $imageUrl]);

    if (!$correct) {
        $remainingHearts = max(0, (int)$entity['hearts'] - 1);
        if ($remainingHearts === 0) {
            $zeroOrder = (int)$round['next_zero_order'];
            lms_q('UPDATE kr_lms_round_entities SET hearts = 0, zero_order = ?, round_points = ?
                WHERE room_id = ? AND scope = ? AND entity_id = ?',
                [$zeroOrder, $zeroOrder, $roomId, $round['scope'], $entityId]);
            lms_q('UPDATE kr_lms_scores SET total_points = total_points + ?
                WHERE room_id = ? AND scope = ? AND entity_id = ?',
                [$zeroOrder, $roomId, $round['scope'], $entityId]);
            lms_q('UPDATE kr_lms_round_state SET next_zero_order = next_zero_order + 1 WHERE room_id = ?', [$roomId]);
        } else {
            lms_q('UPDATE kr_lms_round_entities SET hearts = ? WHERE room_id = ? AND scope = ? AND entity_id = ?',
                [$remainingHearts, $roomId, $round['scope'], $entityId]);
        }
    }

    $alive = lms_q('SELECT entity_id, team_id, turn_order FROM kr_lms_round_entities
        WHERE room_id = ? AND scope = ? AND hearts > 0 ORDER BY turn_order, entity_id',
        [$roomId, $round['scope']])->fetchAll();
    $allTermsRevealed = false;
    if ($correct) {
        $termCount = (int)lms_q('SELECT COUNT(*) FROM kr_questions WHERE category_id = ?',
            [(int)$game['category_id']])->fetchColumn();
        $revealedCount = (int)lms_q('SELECT COUNT(DISTINCT item_id) FROM kr_lms_turns
            WHERE room_id = ? AND correct = 1 AND item_id IS NOT NULL', [$roomId])->fetchColumn();
        $allTermsRevealed = $termCount > 0 && $revealedCount >= $termCount;
    }
    $winnerId = null;
    $nextEntityId = null;
    $nextTeamId = null;
    $phase = 'playing';
    if (count($alive) === 1) {
        $winnerId = (string)$alive[0]['entity_id'];
        lms_q('UPDATE kr_lms_round_entities SET round_points = ?
            WHERE room_id = ? AND scope = ? AND entity_id = ?',
            [(int)$round['round_entity_count'], $roomId, $round['scope'], $winnerId]);
        $phase = 'finished';
        lms_award_round_points($roomId, (string)$round['scope']);
    } elseif (count($alive) === 0) {
        $phase = 'finished';
        lms_award_round_points($roomId, (string)$round['scope']);
    } elseif ($allTermsRevealed) {
        $winnerId = $entityId;
        lms_q('UPDATE kr_lms_round_entities SET round_points = ?
            WHERE room_id = ? AND scope = ? AND entity_id = ?',
            [(int)$round['round_entity_count'], $roomId, $round['scope'], $winnerId]);
        $phase = 'finished';
        lms_award_round_points($roomId, (string)$round['scope']);
    } else {
        $allEntities = lms_q('SELECT entity_id, team_id FROM kr_lms_round_entities
            WHERE room_id = ? AND scope = ? ORDER BY turn_order, entity_id',
            [$roomId, $round['scope']])->fetchAll();
        $allIds = array_map(static function (array $row): string { return (string)$row['entity_id']; }, $allEntities);
        $currentIndex = array_search($entityId, $allIds, true);
        if ($currentIndex === false) lms_fail(500, 'turn_rotation');
        for ($offset = 1; $offset <= count($allEntities); $offset++) {
            $candidate = $allEntities[($currentIndex + $offset) % count($allEntities)];
            if (in_array((string)$candidate['entity_id'], array_column($alive, 'entity_id'), true)) {
                $nextEntityId = (string)$candidate['entity_id'];
                $nextTeamId = $candidate['team_id'] === null ? null : (int)$candidate['team_id'];
                break;
            }
        }
        if ($nextEntityId === null) lms_fail(500, 'turn_rotation');
    }

    $lastTeamId = $round['scope'] === 'team' ? (int)$entity['team_id'] : null;
    $winnerTeamId = $winnerId === null || $round['scope'] !== 'team'
        ? null
        : ((string)$winnerId === $entityId ? (int)$entity['team_id'] : (int)$alive[0]['team_id']);
    lms_q('UPDATE kr_lms_round_state SET current_entity_id = ?, last_entity_id = ?, winner_entity_id = ?
        WHERE room_id = ?', [$nextEntityId, $entityId, $winnerId, $roomId]);
    lms_q('UPDATE kr_lms_game SET phase = ?, current_team_id = ?, turn_no = ?,
        last_team_id = ?, last_answer = ?, last_correct = ?, last_image_url = ?, winner_team_id = ?
        WHERE room_id = ?',
        [$phase, $phase === 'playing' && $round['scope'] === 'team' ? $nextTeamId : null, $turnNo + 1,
         $lastTeamId, $answer, $correct ? 1 : 0, $imageUrl, $winnerTeamId, $roomId]);
    db()->commit();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'reset') {
    if (!$isHost) lms_fail(403, 'host_only');
    db()->beginTransaction();
    lms_q('DELETE FROM kr_lms_turns WHERE room_id = ?', [$roomId]);
    lms_q('DELETE FROM kr_lms_teams WHERE room_id = ?', [$roomId]);
    lms_q('DELETE FROM kr_lms_round_entities WHERE room_id = ?', [$roomId]);
    lms_q("UPDATE kr_lms_game SET phase = 'idle', category_id = NULL, current_team_id = NULL,
        turn_no = 0, last_team_id = NULL, last_answer = NULL, last_correct = NULL,
        last_image_url = NULL, winner_team_id = NULL WHERE room_id = ?", [$roomId]);
    lms_q('UPDATE kr_lms_round_state SET current_entity_id = NULL, last_entity_id = NULL,
        winner_entity_id = NULL, round_entity_count = 0, next_zero_order = 1, scored_at = NULL
        WHERE room_id = ?', [$roomId]);
    db()->commit();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'reset_scores') {
    if (!$isHost) lms_fail(403, 'host_only');
    db()->beginTransaction();
    $game = lms_q('SELECT phase FROM kr_lms_game WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    if (!in_array($game['phase'], ['idle', 'finished'], true)) lms_fail(409, 'running');
    lms_q('DELETE FROM kr_lms_scores WHERE room_id = ?', [$roomId]);
    db()->commit();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action !== 'state') lms_fail(400, 'action');

$game = lms_game($roomId);
$round = lms_round_state($roomId, $game);
$scope = (string)$round['scope'];
$phase = (string)$game['phase'];
$teamRows = lms_q('SELECT t.id, t.name, t.color, t.sort, COUNT(DISTINCT p.discord_id) AS members
    FROM kr_teams t
    LEFT JOIN kr_room_players p ON p.room_id = t.room_id AND p.team_id = t.id
        AND p.discord_id <> ? AND p.last_seen > NOW() - INTERVAL 30 SECOND
    WHERE t.room_id = ?
    GROUP BY t.id, t.name, t.color, t.sort
    ORDER BY t.sort, t.id', [$hostId, $roomId])->fetchAll();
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

$scoreboards = [
    'team' => lms_q('SELECT entity_id AS id, display_name AS name, total_points
        FROM kr_lms_scores WHERE room_id = ? AND scope = \'team\' ORDER BY total_points DESC, display_name',
        [$roomId])->fetchAll(),
    'player' => lms_q('SELECT entity_id AS id, display_name AS name, total_points
        FROM kr_lms_scores WHERE room_id = ? AND scope = \'player\' ORDER BY total_points DESC, display_name',
        [$roomId])->fetchAll(),
];
$scoreMaps = ['team' => [], 'player' => []];
foreach (['team', 'player'] as $scoreScope) {
    foreach ($scoreboards[$scoreScope] as $score) {
        $scoreMaps[$scoreScope][(string)$score['id']] = (int)$score['total_points'];
    }
}

$teams = [];
foreach ($teamRows as $team) {
    $teamId = (int)$team['id'];
    $teams[] = [
        'id' => (string)$teamId,
        'team_id' => $teamId,
        'name' => (string)$team['name'],
        'color' => (string)$team['color'],
        'members' => (int)$team['members'],
        'hearts' => null,
        'total_points' => $scoreMaps['team'][(string)$teamId] ?? 0,
    ];
}

$entries = lms_q('SELECT e.entity_id, e.team_id, e.display_name, e.hearts, e.turn_order,
        e.zero_order, e.round_points, s.total_points
    FROM kr_lms_round_entities e
    LEFT JOIN kr_lms_scores s ON s.room_id = e.room_id AND s.scope = e.scope AND s.entity_id = e.entity_id
    WHERE e.room_id = ? AND e.scope = ? ORDER BY e.turn_order, e.entity_id', [$roomId, $scope])->fetchAll();
$entityRows = [];
foreach ($entries as $entry) {
    $teamId = $entry['team_id'] === null ? null : (int)$entry['team_id'];
    $teamInfo = null;
    if ($teamId !== null) {
        foreach ($teamRows as $team) {
            if ((int)$team['id'] === $teamId) {
                $teamInfo = $team;
                break;
            }
        }
    }
    $entityRows[] = [
        'id' => (string)$entry['entity_id'],
        'team_id' => $teamId,
        'name' => (string)$entry['display_name'],
        'color' => $scope === 'team' && $teamInfo ? (string)$teamInfo['color'] : '#7b2ff7',
        'members' => $scope === 'team' && $teamInfo ? (int)$teamInfo['members'] : 1,
        'hearts' => (int)$entry['hearts'],
        'zero_order' => $entry['zero_order'] === null ? null : (int)$entry['zero_order'],
        'round_points' => $entry['round_points'] === null ? null : (int)$entry['round_points'],
        'total_points' => (int)($entry['total_points'] ?? 0),
        'is_current' => (string)$entry['entity_id'] === (string)$round['current_entity_id'],
    ];
}

if ($phase === 'idle' && $scope === 'player') {
    $entities = [];
    foreach ($playerRows as $player) {
        if ($player['is_host']) continue;
        $entities[] = [
            'id' => $player['id'],
            'team_id' => $player['team_id'],
            'name' => $player['name'],
            'color' => '#7b2ff7',
            'members' => 1,
            'hearts' => null,
            'total_points' => $scoreMaps['player'][$player['id']] ?? 0,
        ];
    }
} else {
    $entities = $phase === 'idle' ? $teams : $entityRows;
}

$categoryName = null;
if (!empty($game['category_id'])) {
    $categoryName = lms_q('SELECT name FROM kr_categories WHERE id = ?', [(int)$game['category_id']])->fetchColumn() ?: null;
}
$lastName = null;
if (!empty($round['last_entity_id'])) {
    $lastName = lms_q('SELECT display_name FROM kr_lms_round_entities
        WHERE room_id = ? AND scope = ? AND entity_id = ?', [$roomId, $scope, $round['last_entity_id']])->fetchColumn() ?: null;
}
$winnerName = null;
if (!empty($round['winner_entity_id'])) {
    $winnerName = lms_q('SELECT display_name FROM kr_lms_round_entities
        WHERE room_id = ? AND scope = ? AND entity_id = ?', [$roomId, $scope, $round['winner_entity_id']])->fetchColumn() ?: null;
}

$categories = [];
if ($isHost) {
    $categories = lms_q("SELECT c.id, c.name, COUNT(q.id) AS terms
        FROM kr_categories c
        LEFT JOIN kr_questions q ON q.category_id = c.id
        WHERE c.modus = 'last_man_standing' AND (c.owner_id = ? OR c.geteilt = 1)
        GROUP BY c.id, c.name ORDER BY c.name", [$hostId])->fetchAll();
}

$terms = [];
$solutionCatalog = [];
if ($phase !== 'idle' && !empty($game['category_id'])) {
    $revealedIds = array_fill_keys(array_map('strval', lms_q(
        'SELECT DISTINCT item_id FROM kr_lms_turns WHERE room_id = ? AND correct = 1 AND item_id IS NOT NULL',
        [$roomId]
    )->fetchAll(PDO::FETCH_COLUMN)), true);
    foreach (lms_q('SELECT id, question, answer, image_url FROM kr_questions WHERE category_id = ? ORDER BY id',
        [(int)$game['category_id']])->fetchAll() as $term) {
        $revealed = isset($revealedIds[(string)$term['id']]);
        $terms[] = [
            'id' => (int)$term['id'],
            'revealed' => $revealed,
            'question' => $revealed ? (string)$term['question'] : null,
            'image_url' => $revealed && !empty($term['image_url']) ? (string)$term['image_url'] : null,
        ];
        if ($isHost) {
            $solutionCatalog[] = [
                'id' => (int)$term['id'],
                'question' => (string)$term['question'],
                'aliases' => array_values(array_filter(array_map('trim', explode(',', (string)$term['answer'])))),
                'image_url' => !empty($term['image_url']) ? (string)$term['image_url'] : null,
                'revealed' => $revealed,
            ];
        }
    }
}

echo json_encode([
    'ok' => true,
    'is_host' => $isHost,
    'phase' => $phase,
    'scope' => $scope,
    'hearts_per_entity' => (int)$round['hearts_per_entity'],
    'round_size' => (int)$round['round_entity_count'],
    'current_entity_id' => $round['current_entity_id'] === null ? null : (string)$round['current_entity_id'],
    'category' => $categoryName,
    'turn_no' => (int)$game['turn_no'],
    'teams' => $teams,
    'entities' => $entities,
    'players' => $playerRows,
    'categories' => $categories,
    'terms' => $terms,
    'solutions' => $isHost ? $solutionCatalog : [],
    'scoreboards' => $scoreboards,
    'last' => $game['last_answer'] === null ? null : [
        'name' => $lastName,
        'answer' => (string)$game['last_answer'],
        'correct' => (bool)$game['last_correct'],
        'image_url' => $game['last_image_url'] ? (string)$game['last_image_url'] : null,
    ],
    'winner' => $winnerName,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
