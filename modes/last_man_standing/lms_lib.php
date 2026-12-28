<?php
// Last Man Standing: team/player lives, round placement and answer images.

function lms_q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function lms_schema(): void
{
    static $ready = false;
    if ($ready) return;

    db()->exec("CREATE TABLE IF NOT EXISTS kr_lms_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'idle',
        category_id INT NULL,
        current_team_id INT NULL,
        turn_no INT NOT NULL DEFAULT 0,
        last_team_id INT NULL,
        last_answer VARCHAR(200) NULL,
        last_correct TINYINT(1) NULL,
        last_image_url VARCHAR(500) NULL,
        winner_team_id INT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_lms_teams (
        room_id INT NOT NULL,
        team_id INT NOT NULL,
        hearts INT NOT NULL DEFAULT 2,
        turn_order INT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, team_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_lms_turns (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        turn_no INT NOT NULL,
        team_id INT NOT NULL,
        answer VARCHAR(200) NOT NULL,
        correct TINYINT(1) NOT NULL,
        item_id INT NULL,
        image_url VARCHAR(500) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_lms_turn (room_id, turn_no)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("ALTER TABLE kr_lms_turns ADD COLUMN IF NOT EXISTS participant_id VARCHAR(128) NULL");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_lms_round_state (
        room_id INT NOT NULL PRIMARY KEY,
        scope VARCHAR(16) NOT NULL DEFAULT 'team',
        hearts_per_entity INT NOT NULL DEFAULT 2,
        current_entity_id VARCHAR(128) NULL,
        last_entity_id VARCHAR(128) NULL,
        winner_entity_id VARCHAR(128) NULL,
        round_entity_count INT NOT NULL DEFAULT 0,
        next_zero_order INT NOT NULL DEFAULT 1,
        scored_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_lms_round_entities (
        room_id INT NOT NULL,
        scope VARCHAR(16) NOT NULL,
        entity_id VARCHAR(128) NOT NULL,
        team_id INT NULL,
        display_name VARCHAR(191) NOT NULL,
        hearts INT NOT NULL,
        turn_order INT NOT NULL,
        zero_order INT NULL,
        round_points INT NULL,
        PRIMARY KEY (room_id, scope, entity_id),
        KEY ix_lms_round_turn (room_id, scope, hearts, turn_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_lms_scores (
        room_id INT NOT NULL,
        scope VARCHAR(16) NOT NULL,
        entity_id VARCHAR(128) NOT NULL,
        display_name VARCHAR(191) NOT NULL,
        total_points INT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, scope, entity_id),
        KEY ix_lms_score_total (room_id, scope, total_points)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

function lms_game(int $roomId): array
{
    lms_q('INSERT IGNORE INTO kr_lms_game (room_id) VALUES (?)', [$roomId]);
    return lms_q('SELECT * FROM kr_lms_game WHERE room_id = ?', [$roomId])->fetch() ?: [];
}

function lms_round_state(int $roomId, array $game): array
{
    lms_q('INSERT IGNORE INTO kr_lms_round_state (room_id) VALUES (?)', [$roomId]);
    $hasRoundEntries = (int)lms_q('SELECT COUNT(*) FROM kr_lms_round_entities WHERE room_id = ?', [$roomId])->fetchColumn() > 0;
    if (($game['phase'] ?? 'idle') !== 'idle' && !$hasRoundEntries) {
        db()->beginTransaction();
        lms_q('SELECT room_id FROM kr_lms_round_state WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
        $entryCount = (int)lms_q('SELECT COUNT(*) FROM kr_lms_round_entities WHERE room_id = ?', [$roomId])->fetchColumn();
        if ($entryCount === 0) {
            $legacyTeams = lms_q('SELECT s.team_id, s.hearts, s.turn_order, t.name
                FROM kr_lms_teams s
                JOIN kr_teams t ON t.id = s.team_id AND t.room_id = s.room_id
                WHERE s.room_id = ? ORDER BY s.turn_order, s.team_id', [$roomId])->fetchAll();
            if ($legacyTeams) {
                $wrongTeams = lms_q('SELECT team_id FROM kr_lms_turns
                    WHERE room_id = ? AND correct = 0 ORDER BY turn_no', [$roomId])->fetchAll(PDO::FETCH_COLUMN);
                $zeroOrderByTeam = [];
                foreach ($wrongTeams as $teamId) {
                    $teamId = (string)$teamId;
                    if (!isset($zeroOrderByTeam[$teamId])) $zeroOrderByTeam[$teamId] = count($zeroOrderByTeam) + 1;
                }

                $insertEntry = db()->prepare('INSERT INTO kr_lms_round_entities
                    (room_id, scope, entity_id, team_id, display_name, hearts, turn_order, zero_order, round_points)
                    VALUES (?, \'team\', ?, ?, ?, ?, ?, ?, ?)');
                $insertScore = db()->prepare('INSERT INTO kr_lms_scores (room_id, scope, entity_id, display_name)
                    VALUES (?, \'team\', ?, ?) ON DUPLICATE KEY UPDATE display_name = VALUES(display_name)');
                foreach ($legacyTeams as $team) {
                    $teamId = (int)$team['team_id'];
                    $hearts = (int)$team['hearts'];
                    $zeroOrder = null;
                    if ($hearts === 0) {
                        $zeroOrder = $zeroOrderByTeam[(string)$teamId] ?? (count($zeroOrderByTeam) + 1);
                        $zeroOrderByTeam[(string)$teamId] = $zeroOrder;
                    }
                    $insertEntry->execute([$roomId, (string)$teamId, $teamId, (string)$team['name'], $hearts,
                        (int)$team['turn_order'], $zeroOrder, $zeroOrder]);
                    $insertScore->execute([$roomId, (string)$teamId, (string)$team['name']]);
                    if ($zeroOrder !== null) {
                        lms_q('UPDATE kr_lms_scores SET total_points = total_points + ?
                            WHERE room_id = ? AND scope = \'team\' AND entity_id = ?',
                            [$zeroOrder, $roomId, (string)$teamId]);
                    }
                }

                $entityCount = count($legacyTeams);
                $winnerId = !empty($game['winner_team_id']) ? (string)$game['winner_team_id'] : null;
                if (($game['phase'] ?? '') === 'finished' && $winnerId !== null) {
                    lms_q('UPDATE kr_lms_round_entities SET round_points = ? WHERE room_id = ? AND scope = \'team\' AND entity_id = ?',
                        [$entityCount, $roomId, $winnerId]);
                }
                lms_q('UPDATE kr_lms_round_state SET scope = \'team\', hearts_per_entity = 2,
                    current_entity_id = ?, last_entity_id = NULL, winner_entity_id = ?,
                    round_entity_count = ?, next_zero_order = ?, scored_at = NULL WHERE room_id = ?',
                    [$game['current_team_id'] === null ? null : (string)$game['current_team_id'],
                     $winnerId, $entityCount, count($zeroOrderByTeam) + 1, $roomId]);
                if (($game['phase'] ?? '') === 'finished' && $winnerId !== null) {
                    lms_award_round_points($roomId, 'team');
                }
            }
        }
        db()->commit();
    }

    return lms_q('SELECT * FROM kr_lms_round_state WHERE room_id = ?', [$roomId])->fetch() ?: [
        'room_id' => $roomId,
        'scope' => 'team',
        'hearts_per_entity' => 2,
        'current_entity_id' => null,
        'last_entity_id' => null,
        'winner_entity_id' => null,
        'round_entity_count' => 0,
        'next_zero_order' => 1,
        'scored_at' => null,
    ];
}

function lms_award_round_points(int $roomId, string $scope): void
{
    $round = lms_q('SELECT scored_at FROM kr_lms_round_state WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
    if (!$round || $round['scored_at'] !== null) return;

    $entries = lms_q('SELECT entity_id, round_points FROM kr_lms_round_entities
        WHERE room_id = ? AND scope = ? AND zero_order IS NULL AND round_points IS NOT NULL',
        [$roomId, $scope])->fetchAll();
    $updateScore = db()->prepare('UPDATE kr_lms_scores SET total_points = total_points + ?
        WHERE room_id = ? AND scope = ? AND entity_id = ?');
    foreach ($entries as $entry) {
        $updateScore->execute([(int)$entry['round_points'], $roomId, $scope, (string)$entry['entity_id']]);
    }
    lms_q('UPDATE kr_lms_round_state SET scored_at = NOW() WHERE room_id = ?', [$roomId]);
}

function lms_normalize(string $value): string
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)), 'UTF-8');
}

function lms_find_term(int $categoryId, string $answer): ?array
{
    $target = lms_normalize($answer);
    if ($target === '') return null;

    foreach (lms_q('SELECT id, question, answer, image_url FROM kr_questions WHERE category_id = ?', [$categoryId])->fetchAll() as $item) {
        $forms = [(string)$item['question']];
        foreach (explode(',', (string)$item['answer']) as $alias) {
            if (trim($alias) !== '') $forms[] = $alias;
        }
        foreach ($forms as $form) {
            if (lms_normalize($form) === $target) {
                return ['id' => (int)$item['id'], 'image_url' => trim((string)($item['image_url'] ?? ''))];
            }
        }
    }

    return null;
}

function lms_fail(int $status, string $error): void
{
    if (db()->inTransaction()) db()->rollBack();
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

