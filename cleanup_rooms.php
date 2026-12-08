<?php
// Version 1.1
// Löscht Räume und alle zugehörigen Spieldaten, die älter als CLEANUP_DAYS Tage sind.
// Läuft per Cronjob über den Browser-Aufruf mit Schlüssel (siehe Anleitung).

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

const CLEANUP_DAYS = 30;

// Tabellen mit room_id: werden zuerst geleert, danach die Räume selbst.
// Fehlt eine Tabelle, wird sie übersprungen.
const ROOM_TABLES = [
    'kr_teams', 'kr_room_players', 'kr_board', 'kr_board_log', 'kr_played', 'kr_active',
    'kr_dd_game', 'kr_dd_used',
    'kr_ei_answers', 'kr_ei_game', 'kr_ei_players', 'kr_ei_spies', 'kr_ei_schild', 'kr_ei_strokes', 'kr_ei_used',
    'kr_hearts_answers', 'kr_hearts_game', 'kr_hearts_players', 'kr_hearts_votes',
    'kr_ww_aktionen', 'kr_ww_stimmen', 'kr_ww_players', 'kr_ww_game',
    'kr_slf_antworten', 'kr_slf_punkte', 'kr_slf_game',
    'kr_mm_game', 'kr_mm_striche', 'kr_mm_chat', 'kr_mm_treffer', 'kr_mm_woerter',
    'kr_hl_tipps', 'kr_hl_punkte', 'kr_hl_state',
    'kr_aktivitaet_punkte', 'kr_aktivitaet_state',
    'kr_room_settings',
];

// Nur über Cronjob / Kommandozeile oder mit gültigem Schlüssel aufrufbar
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    if (!defined('CLEANUP_KEY') || !hash_equals(CLEANUP_KEY, $_GET['key'] ?? '')) {
        http_response_code(403);
        exit("forbidden\n");
    }
}

$pdo = db();

// Einladungen und Erinnerungen nach 30 Tagen löschen (vor dem Raum-Teil, damit es immer läuft)
$inv = $pdo->prepare('DELETE FROM kr_invites WHERE created_at < NOW() - INTERVAL 30 DAY');
$inv->execute();
echo "kr_invites: " . $inv->rowCount() . " alte Einladungen gelöscht\n";
$rem = $pdo->prepare('DELETE FROM kr_reminders WHERE remind_at < NOW() - INTERVAL 30 DAY');
$rem->execute();
echo "kr_reminders: " . $rem->rowCount() . " alte Erinnerungen gelöscht\n";

$stmt = $pdo->prepare('SELECT id FROM kr_rooms WHERE created_at < NOW() - INTERVAL ' . (int)CLEANUP_DAYS . ' DAY');
$stmt->execute();
$ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

if (!$ids) {
    echo "Keine alten Räume gefunden.\n";
    exit;
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));

// Stimmen haben keine room_id: sie hängen an den Antworten
try {
    $del = $pdo->prepare("DELETE FROM kr_slf_stimmen WHERE antwort_id IN (SELECT id FROM kr_slf_antworten WHERE room_id IN ({$placeholders}))");
    $del->execute($ids);
    echo "kr_slf_stimmen: " . $del->rowCount() . " Zeilen gelöscht\n";
} catch (PDOException $e) {
    echo "kr_slf_stimmen: übersprungen (" . $e->getCode() . ")\n";
}

foreach (ROOM_TABLES as $table) {
    try {
        $del = $pdo->prepare("DELETE FROM {$table} WHERE room_id IN ({$placeholders})");
        $del->execute($ids);
        echo "{$table}: " . $del->rowCount() . " Zeilen gelöscht\n";
    } catch (PDOException $e) {
        echo "{$table}: übersprungen (" . $e->getCode() . ")\n";
    }
}

$del = $pdo->prepare("DELETE FROM kr_rooms WHERE id IN ({$placeholders})");
$del->execute($ids);
echo "kr_rooms: " . $del->rowCount() . " Räume gelöscht\n";
// Version 1.1