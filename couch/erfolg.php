<?php
// Version 1.0
// Erfolge für Spiele am Gerät. Nur feste Codes mit einer Mindestbedingung werden angenommen.
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/achievements_lib.php';

header('Content-Type: application/json; charset=utf-8');
$user = $_SESSION['discord_user'] ?? null;
if (!$user || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}

$code = (string)($_POST['code'] ?? '');
$wert = isset($_POST['wert']) ? (float)$_POST['wert'] : 0;

// Code => Bedingung für den übermittelten Wert
$regeln = [
    'reaktion_flink' => fn($w) => $w > 0 && $w < 250,
    'merk_meister'   => fn($w) => $w >= 8,
    'memory_paare'   => fn($w) => $w >= 8,
    'vier_sieg'      => fn($w) => true,
    'schach_matt'    => fn($w) => true,
    'schiffe_sieg'   => fn($w) => true,
    'galgen_sieg'    => fn($w) => true,
    'feuer_sieg'     => fn($w) => true,
    'wer_errat'      => fn($w) => true,
];

if (!isset($regeln[$code]) || !$regeln[$code]($wert)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

achievement_grant((string)$user['id'], $code);
echo json_encode(['ok' => true]);
