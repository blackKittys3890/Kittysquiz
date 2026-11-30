<?php
// Version 1.0
// Meldet die Serie bei „Höher oder tiefer“. Ab zehn richtigen Einschätzungen in Folge gibt es das Achievement „Schätzkünstler“.
// Hinweis: Die Serie kommt vom Browser. Das ist für ein Abzeichen ausreichend, aber nicht manipulationssicher.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/achievements_lib.php';

header('Content-Type: application/json; charset=utf-8');
$user = $_SESSION['discord_user'] ?? null;
if (!$user || !empty($user['guest']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit;
}
$serie = (int)($_POST['serie'] ?? 0);
if ($serie >= 10) {
    achievement_grant((string)$user['id'], 'schaetz');
}
echo json_encode(['ok' => true]);
// Version 1.0
