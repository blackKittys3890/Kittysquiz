<?php

error_reporting(E_ALL);
// Version 1.2
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';

header('Content-Type: application/json; charset=utf-8');

$user = $_SESSION['discord_user'] ?? null;
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'login']);
    exit;
}

$code = strtoupper($_GET['code'] ?? '');
$stmt = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
$stmt->execute([$code]);
$room = $stmt->fetch();
if (!$room) {
    http_response_code(404);
    echo json_encode(['error' => 'room']);
    exit;
}

// Nur Mitglieder des Raums bekommen einen Zugang zum Audio/Video
$isHost = $room['host_id'] === $user['id'];
if (!$isHost) {
    $m = db()->prepare('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?');
    $m->execute([(int)$room['id'], (string)$user['id']]);
    if (!$m->fetchColumn()) {
        http_response_code(403);
        echo json_encode(['error' => 'not_member']);
        exit;
    }
}

// Der Host ist Konferenzleiter (kann andere stummschalten und entfernen)
$audioOnly = ($_GET['purpose'] ?? '') === 'shared_audio';
$identity = $audioOnly
    ? 'kr-audio-' . (string)$user['id'] . '-' . bin2hex(random_bytes(6))
    : (string)$user['id'];
$token = livekit_token(
    $identity,
    (string)($user['name'] ?? $user['username'] ?? 'Spieler'),
    'kr-' . $code,
    $audioOnly ? false : $isHost,
    $audioOnly ? $isHost : null
);

echo json_encode([
    'token' => $token,
    'url' => LIVEKIT_URL,
    'audioOnly' => $audioOnly,
    'ownerId' => (string)$user['id'],
]);
// Version 1.0

/**
 * Erzeugt einen signierten LiveKit-Zugangsschlüssel (JWT, HS256). Ohne Bibliothek.
 */
function livekit_token(string $identity, string $name, string $room, bool $admin, ?bool $canPublish = null): string
{
    $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

    $now = time();
    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $payload = [
        'iss'  => LIVEKIT_API_KEY,
        'sub'  => $identity,
        'name' => $name,
        'nbf'  => $now - 10,
        'exp'  => $now + 6 * 3600,
        'video' => [
            'room'           => $room,
            'roomJoin'       => true,
            'canPublish'     => $canPublish ?? true,
            'canSubscribe'   => true,
            'canPublishData' => true,
            'roomAdmin'      => $admin,
        ],
    ];

    $segments = $b64(json_encode($header)) . '.' . $b64(json_encode($payload));
    $sig = hash_hmac('sha256', $segments, LIVEKIT_API_SECRET, true);
    return $segments . '.' . $b64($sig);
}