<?php
// Version 1.3
// Schnittstelle für Höher oder tiefer im Raum: Status, neue Runde, Tipp abgeben, aufdecken.
// DEBUG: Fehlertext ausgeben, damit die Ursache sichtbar wird. Danach wieder entfernen.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'server', 'detail' => $e->getMessage()]);
});
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'fatal', 'detail' => $err['message'] . ' in ' . basename($err['file']) . ':' . $err['line']]);
    }
});

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

// Tabellen des Modus anlegen, falls sie auf dem Server noch fehlen (sonst leere 500er-Antwort)
db()->exec("CREATE TABLE IF NOT EXISTS kr_hl_state (
    room_id INT NOT NULL PRIMARY KEY,
    runde INT NOT NULL DEFAULT 0,
    a_name VARCHAR(255) NOT NULL,
    a_bild VARCHAR(500) NULL,
    a_herzen INT NOT NULL,
    b_name VARCHAR(255) NOT NULL,
    b_bild VARCHAR(500) NULL,
    b_herzen INT NOT NULL,
    aufgedeckt TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
db()->exec("CREATE TABLE IF NOT EXISTS kr_hl_tipps (
    room_id INT NOT NULL,
    runde INT NOT NULL,
    discord_id VARCHAR(32) NOT NULL,
    wahl VARCHAR(8) NOT NULL,
    PRIMARY KEY (room_id, runde, discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
db()->exec("CREATE TABLE IF NOT EXISTS kr_hl_punkte (
    room_id INT NOT NULL,
    discord_id VARCHAR(32) NOT NULL,
    punkte INT NOT NULL DEFAULT 0,
    PRIMARY KEY (room_id, discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$user = $_SESSION['discord_user'] ?? null;
if (!$user) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'login']); exit; }
$me = (string)$user['id'];

function hr_fail(int $status, string $error): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
}

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$st = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) hr_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = (string)$room['host_id'] === $me;

$mit = db()->prepare('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?');
$mit->execute([$roomId, $me]);
if (!$isHost && !$mit->fetchColumn()) hr_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');
if (in_array($aktion, ['new', 'reveal'], true)) {
    if (!$isHost) hr_fail(403, 'host_only');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') hr_fail(405, 'post');
}

// Eigene oder geteilte Höher-oder-tiefer-Einträge des Hosts
function hr_pool(string $hostId): array
{
    $st = db()->prepare("SELECT q.question, q.answer, q.image_url FROM kr_questions q
        JOIN kr_categories c ON c.id = q.category_id
        WHERE c.modus = 'higher_lower' AND (c.owner_id = ? OR c.geteilt = 1) AND q.answer REGEXP '^[0-9]+$'");
    $st->execute([$hostId]);
    $rows = [];
    foreach ($st->fetchAll() as $z) {
        $rows[] = ['name' => (string)$z['question'], 'bild' => (string)($z['image_url'] ?? ''), 'herzen' => (int)$z['answer']];
    }
    return $rows;
}

if ($aktion === 'new') {
    $pool = hr_pool((string)$room['host_id']);
    if (count($pool) < 2) hr_fail(400, 'no_items');
    $a = $pool[array_rand($pool)];
    do { $b = $pool[array_rand($pool)]; } while (count($pool) > 1 && $b['name'] === $a['name']);
    $runde = (int)db()->query('SELECT COALESCE(MAX(runde), 0) FROM kr_hl_state WHERE room_id = ' . $roomId)->fetchColumn() + 1;
    db()->prepare('INSERT INTO kr_hl_state (room_id, runde, a_name, a_bild, a_herzen, b_name, b_bild, b_herzen, aufgedeckt)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
        ON DUPLICATE KEY UPDATE runde = VALUES(runde), a_name = VALUES(a_name), a_bild = VALUES(a_bild), a_herzen = VALUES(a_herzen),
        b_name = VALUES(b_name), b_bild = VALUES(b_bild), b_herzen = VALUES(b_herzen), aufgedeckt = 0')
        ->execute([$roomId, $runde, $a['name'], $a['bild'], $a['herzen'], $b['name'], $b['bild'], $b['herzen']]);
}
elseif ($aktion === 'tipp') {
    $wahl = (string)($_REQUEST['wahl'] ?? '');
    if (!in_array($wahl, ['hoeher', 'tiefer'], true)) hr_fail(400, 'wahl');
    $st = db()->prepare('SELECT runde, aufgedeckt FROM kr_hl_state WHERE room_id = ?');
    $st->execute([$roomId]);
    $r = $st->fetch();
    if (!$r || (int)$r['aufgedeckt'] === 1) hr_fail(400, 'no_round');
    db()->prepare('INSERT IGNORE INTO kr_hl_tipps (room_id, runde, discord_id, wahl) VALUES (?, ?, ?, ?)')
        ->execute([$roomId, (int)$r['runde'], $me, $wahl]);
}
elseif ($aktion === 'reveal') {
    $st = db()->prepare('SELECT runde, a_herzen, b_herzen, aufgedeckt FROM kr_hl_state WHERE room_id = ?');
    $st->execute([$roomId]);
    $r = $st->fetch();
    if (!$r) hr_fail(400, 'no_round');
    if ((int)$r['aufgedeckt'] === 0) {
        $hoeher = (int)$r['b_herzen'] > (int)$r['a_herzen'];
        $gleich = (int)$r['b_herzen'] === (int)$r['a_herzen'];
        $tipps = db()->prepare('SELECT discord_id, wahl FROM kr_hl_tipps WHERE room_id = ? AND runde = ?');
        $tipps->execute([$roomId, (int)$r['runde']]);
        foreach ($tipps->fetchAll() as $t) {
            $richtig = $gleich || ($t['wahl'] === 'hoeher' ? $hoeher : !$hoeher);
            if ($richtig) {
                db()->prepare('INSERT INTO kr_hl_punkte (room_id, discord_id, punkte) VALUES (?, ?, 1)
                    ON DUPLICATE KEY UPDATE punkte = punkte + 1')->execute([$roomId, (string)$t['discord_id']]);
            }
        }
        db()->prepare('UPDATE kr_hl_state SET aufgedeckt = 1 WHERE room_id = ?')->execute([$roomId]);
    }
}

// Status
$st = db()->prepare('SELECT * FROM kr_hl_state WHERE room_id = ?');
$st->execute([$roomId]);
$r = $st->fetch() ?: null;

$tippsAnzahl = 0;
$meinTipp = null;
$tipps = [];
if ($r) {
    $t = db()->prepare('SELECT discord_id, wahl FROM kr_hl_tipps WHERE room_id = ? AND runde = ?');
    $t->execute([$roomId, (int)$r['runde']]);
    foreach ($t->fetchAll() as $row) {
        $tipps[(string)$row['discord_id']] = (string)$row['wahl'];
        if ((string)$row['discord_id'] === $me) $meinTipp = (string)$row['wahl'];
    }
    $tippsAnzahl = count($tipps);
}
$aufgedeckt = $r && (int)$r['aufgedeckt'] === 1;

$st = db()->prepare('SELECT rp.discord_id, rp.username, COALESCE(p.punkte, 0) AS punkte
    FROM kr_room_players rp
    LEFT JOIN kr_hl_punkte p ON p.room_id = rp.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = rp.discord_id COLLATE utf8mb4_unicode_ci
    WHERE rp.room_id = ? AND rp.last_seen > NOW() - INTERVAL 10 SECOND ORDER BY punkte DESC, rp.username');
$st->execute([$roomId]);
$spieler = [];
foreach ($st->fetchAll() as $p) {
    $id = (string)$p['discord_id'];
    $spieler[] = ['id' => $id, 'name' => (string)$p['username'], 'punkte' => (int)$p['punkte'],
        'getippt' => isset($tipps[$id]), 'tipp' => $aufgedeckt ? ($tipps[$id] ?? null) : null];
}

$ausgabe = ['ok' => true, 'host' => $isHost, 'spieler' => $spieler, 'runde' => null, 'mein_tipp' => $meinTipp, 'tipps' => $tippsAnzahl];
if ($r) {
    $ausgabe['runde'] = [
        'nr' => (int)$r['runde'],
        'a' => ['name' => $r['a_name'], 'bild' => $r['a_bild'], 'herzen' => (int)$r['a_herzen']],
        'b' => $aufgedeckt ? ['name' => $r['b_name'], 'bild' => $r['b_bild'], 'herzen' => (int)$r['b_herzen']] : null,
        'aufgedeckt' => $aufgedeckt,
    ];
}
echo json_encode($ausgabe, JSON_UNESCAPED_UNICODE);
// Version 1.0
