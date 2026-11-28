<?php
// Version 1.0
// CSV-Export der Spielergebnisse für Host/Lehrkraft. Nur für Räume, die man selbst geleitet hat.
// Aufruf: /export_csv.php (alle eigenen Spiele) oder /export_csv.php?id=HISTORY_ID (ein Spiel)
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$user = $_SESSION['discord_user'] ?? null;
if (!$user || is_guest()) { header('Location: /index.php'); exit; }
$me = (string)$user['id'];

$sql = '
    SELECT h.id, h.round_played, h.results, h.created_at, r.code
    FROM kr_history h
    JOIN kr_rooms r ON r.id = h.room_id
    WHERE r.host_id = ?
';
$params = [$me];
if (!empty($_GET['id'])) {
    $sql .= ' AND h.id = ?';
    $params[] = (int)$_GET['id'];
}
$sql .= ' ORDER BY h.id DESC LIMIT 1000';

$st = db()->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// Excel-freundliche CSV: Semikolon und UTF-8 mit BOM
$filename = 'kittysquiz_ergebnisse_' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');
fputcsv($out, ['Datum', 'Raum', 'Runde', 'Team', 'Punkte', 'Gewinner', 'Mitglieder'], ';');

foreach ($rows as $r) {
    $teams = json_decode((string)$r['results'], true) ?: [];
    $max = null;
    foreach ($teams as $t) {
        $max = max($max ?? PHP_INT_MIN, (int)($t['points'] ?? 0));
    }
    foreach ($teams as $t) {
        $names = [];
        foreach (($t['members'] ?? []) as $m) {
            $names[] = (string)($m['name'] ?? '');
        }
        $pts = (int)($t['points'] ?? 0);
        fputcsv($out, [
            (string)$r['created_at'],
            (string)$r['code'],
            (int)$r['round_played'],
            (string)($t['name'] ?? ''),
            $pts,
            $pts === $max ? 'ja' : 'nein',
            implode(', ', $names),
        ], ';');
    }
}
fclose($out);
exit;
