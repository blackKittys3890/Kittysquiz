<?php
// Last Man Standing: Team-Leben, Rundenstand und Antwortbilder.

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
    $ready = true;
}

function lms_game(int $roomId): array
{
    lms_q('INSERT IGNORE INTO kr_lms_game (room_id) VALUES (?)', [$roomId]);
    return lms_q('SELECT * FROM kr_lms_game WHERE room_id = ?', [$roomId])->fetch() ?: [];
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

