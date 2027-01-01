<?php
// Version 1.0
// Codenames: Schnittstelle für Status, Teamwahl, Start, Hinweis, Aufdecken und Zugende.
// Kein Host: jeder Mitspielende darf starten, sobald beide Teams besetzt sind.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/cn_lib.php';

header('Content-Type: application/json; charset=utf-8');
cn_schema();

function cn_fail(int $status, string $error): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

function cn_ok(array $d = []): void {
    echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = $_SESSION['discord_user'] ?? null;
if (!$user) cn_fail(403, 'login');
$me = (string)$user['id'];

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$room = cn_q('SELECT id FROM kr_rooms WHERE code = ?', [$code])->fetch();
if (!$room) cn_fail(404, 'room');
$roomId = (int)$room['id'];

$mitglied = cn_q('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetchColumn();
if (!$mitglied) cn_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');
if ($aktion !== 'state' && $_SERVER['REQUEST_METHOD'] !== 'POST') cn_fail(405, 'post');

cn_q('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?', [$roomId, $me]);
cn_q('INSERT IGNORE INTO kr_cn_game (room_id) VALUES (?)', [$roomId]);
$g = cn_q('SELECT * FROM kr_cn_game WHERE room_id = ?', [$roomId])->fetch();

// Eigene Zeile im Spielerbestand (Team und Meister-Rolle)
cn_q('INSERT IGNORE INTO kr_cn_spieler (room_id, discord_id) VALUES (?, ?)', [$roomId, $me]);
$ich = cn_q('SELECT team, meister FROM kr_cn_spieler WHERE room_id = ? AND discord_id = ?', [$roomId, $me])->fetch();
$meinTeam = (string)$ich['team'];
$binMeister = (bool)$ich['meister'];

$andere = fn(string $t): string => $t === 'rot' ? 'blau' : 'rot';

// Zug weitergeben
$zugWechseln = function (string $amZug) use ($roomId, $andere): void {
    cn_q("UPDATE kr_cn_game SET am_zug = ?, zug_phase = 'hinweis', rest_versuche = 0, hinweis_wort = NULL, hinweis_zahl = NULL
        WHERE room_id = ? AND am_zug = ? AND zug_phase = 'raten'",
        [$andere($amZug), $roomId, $amZug]);
};

if ($aktion === 'team') {
    if ($g['phase'] !== 'teams') cn_fail(409, 'running');
    $team = (string)($_POST['team'] ?? '');
    if (!in_array($team, ['rot', 'blau'], true)) cn_fail(400, 'team');
    cn_q('UPDATE kr_cn_spieler SET team = ? WHERE room_id = ? AND discord_id = ?', [$team, $roomId, $me]);
    cn_ok();
}

if ($aktion === 'start') {
    if ($g['phase'] !== 'teams' && $g['phase'] !== 'ende') cn_fail(409, 'running');
    // Join mit COLLATE auf beiden Seiten, sonst SQL-Fehler 1267 (unterschiedliche Sortierung)
    $spieler = cn_q("SELECT p.discord_id, p.team FROM kr_cn_spieler p
        JOIN kr_room_players rp ON rp.room_id = p.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = rp.discord_id COLLATE utf8mb4_unicode_ci
        WHERE p.room_id = ? AND p.team IN ('rot','blau') AND (rp.discord_id LIKE 'bot\\_%' OR rp.last_seen > NOW() - INTERVAL 10 SECOND)", [$roomId])->fetchAll();
    $rot = array_values(array_filter($spieler, fn($s) => $s['team'] === 'rot'));
    $blau = array_values(array_filter($spieler, fn($s) => $s['team'] === 'blau'));
    if (count($rot) < 2 || count($blau) < 2) cn_fail(409, 'zu_wenige');

    $start = random_int(0, 1) ? 'rot' : 'blau';
    cn_q('UPDATE kr_cn_spieler SET meister = 0 WHERE room_id = ?', [$roomId]);
    foreach (['rot' => $rot, 'blau' => $blau] as $t => $liste) {
        $m = $liste[array_rand($liste)];
        cn_q('UPDATE kr_cn_spieler SET meister = 1 WHERE room_id = ? AND discord_id = ?', [$roomId, $m['discord_id']]);
    }

    $feld = cn_spielfeld(cn_woerter(), $start);
    cn_q('DELETE FROM kr_cn_karten WHERE room_id = ?', [$roomId]);
    foreach ($feld as $pos => $karte) {
        cn_q('INSERT INTO kr_cn_karten (room_id, pos, wort, farbe) VALUES (?, ?, ?, ?)', [$roomId, $pos, $karte['wort'], $karte['farbe']]);
    }
    cn_q("UPDATE kr_cn_game SET phase = 'spiel', runde = runde + 1, start_team = ?, am_zug = ?, zug_phase = 'hinweis', rest_versuche = 0, hinweis_wort = NULL, hinweis_zahl = NULL, gewinner = NULL WHERE room_id = ?",
        [$start, $start, $roomId]);
    cn_ok();
}

if ($aktion === 'hinweis') {
    if ($g['phase'] !== 'spiel' || $g['zug_phase'] !== 'hinweis') cn_fail(409, 'falsche_phase');
    if (!$binMeister || $meinTeam !== $g['am_zug']) cn_fail(403, 'nur_meister');
    $wort = trim((string)($_POST['wort'] ?? ''));
    $zahl = (int)($_POST['zahl'] ?? -1);
    $feld = cn_q('SELECT wort FROM kr_cn_karten WHERE room_id = ?', [$roomId])->fetchAll();
    if (!cn_hinweis_gueltig($wort, $zahl, array_map(fn($r) => ['wort' => $r['wort']], $feld))) cn_fail(400, 'hinweis');
    cn_q("UPDATE kr_cn_game SET zug_phase = 'raten', hinweis_wort = ?, hinweis_zahl = ?, rest_versuche = ? WHERE room_id = ?",
        [mb_substr($wort, 0, 40), $zahl, $zahl === 0 ? 1 : $zahl + 1, $roomId]);
    cn_ok();
}

if ($aktion === 'aufdecken') {
    if ($g['phase'] !== 'spiel' || $g['zug_phase'] !== 'raten') cn_fail(409, 'falsche_phase');
    if ($binMeister || $meinTeam !== $g['am_zug']) cn_fail(403, 'nur_team_am_zug');
    $pos = (int)($_POST['pos'] ?? -1);

    $db = db();
    $db->beginTransaction();
    try {
        $karte = cn_q('SELECT farbe, aufgedeckt FROM kr_cn_karten WHERE room_id = ? AND pos = ? FOR UPDATE', [$roomId, $pos])->fetch();
        if (!$karte) {
            $db->rollBack();
            cn_fail(400, 'pos');
        }
        if ((int)$karte['aufgedeckt'] === 1) {
            $db->rollBack();
            cn_fail(409, 'schon_offen');
        }

        $g = cn_q('SELECT * FROM kr_cn_game WHERE room_id = ? FOR UPDATE', [$roomId])->fetch();
        if (!$g || $g['phase'] !== 'spiel' || $g['zug_phase'] !== 'raten') {
            $db->rollBack();
            cn_fail(409, 'falsche_phase');
        }
        if ($meinTeam !== $g['am_zug']) {
            $db->rollBack();
            cn_fail(409, 'zug_geaendert');
        }

        cn_q('UPDATE kr_cn_karten SET aufgedeckt = 1 WHERE room_id = ? AND pos = ? AND aufgedeckt = 0', [$roomId, $pos]);
        $farbe = (string)$karte['farbe'];

        // Gewinn prüfen
        $alle = cn_q('SELECT farbe, aufgedeckt FROM kr_cn_karten WHERE room_id = ?', [$roomId])->fetchAll();
        $feldStatus = array_map(fn($r) => ['farbe' => $r['farbe'], 'aufgedeckt' => (bool)$r['aufgedeckt']], $alle);
        $sieger = cn_gewinner($feldStatus, (string)$g['am_zug'], $farbe);
        if ($sieger !== null) {
            cn_q("UPDATE kr_cn_game SET phase = 'ende', zug_phase = 'hinweis', gewinner = ? WHERE room_id = ?", [$sieger, $roomId]);
            $db->commit();
            cn_ok();
        }

        if ($farbe !== $g['am_zug']) {
            $zugWechseln((string)$g['am_zug']);       // falsche Farbe oder neutral oder Gegner: Zug vorbei
        } else {
            $rest = (int)$g['rest_versuche'] - 1;
            if ($rest <= 0) {
                $zugWechseln((string)$g['am_zug']);
            } else {
                cn_q('UPDATE kr_cn_game SET rest_versuche = ? WHERE room_id = ?', [$rest, $roomId]);
            }
        }
        $db->commit();
        cn_ok();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

if ($aktion === 'zug_beenden') {
    if ($g['phase'] !== 'spiel' || $g['zug_phase'] !== 'raten') cn_fail(409, 'falsche_phase');
    if ($binMeister || $meinTeam !== $g['am_zug']) cn_fail(403, 'nur_team_am_zug');
    $zugWechseln((string)$g['am_zug']);
    cn_ok();
}

if ($aktion !== 'state') cn_fail(400, 'aktion');

// Zustand für die Seite
// Alle, die gerade in der Lobby sind (aktiv in den letzten 10 Sekunden); Team kommt aus kr_cn_spieler, falls schon gewählt
$spieler = cn_q("SELECT rp.discord_id, COALESCE(p.team, '') AS team, COALESCE(p.meister, 0) AS meister, COALESCE(rp.username, rp.discord_id) AS name
    FROM kr_room_players rp
    LEFT JOIN kr_cn_spieler p ON p.room_id = rp.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = rp.discord_id COLLATE utf8mb4_unicode_ci
    WHERE rp.room_id = ? AND (rp.discord_id LIKE 'bot\\_%' OR rp.last_seen > NOW() - INTERVAL 10 SECOND)
    ORDER BY name", [$roomId])->fetchAll();

$karten = [];
foreach (cn_q('SELECT pos, wort, farbe, aufgedeckt FROM kr_cn_karten WHERE room_id = ? ORDER BY pos', [$roomId])->fetchAll() as $k) {
    $zeigen = (int)$k['aufgedeckt'] === 1 || $binMeister || $g['phase'] === 'ende';
    $karten[] = [
        'pos' => (int)$k['pos'],
        'wort' => (string)$k['wort'],
        'aufgedeckt' => (int)$k['aufgedeckt'] === 1,
        'farbe' => $zeigen ? (string)$k['farbe'] : null,
    ];
}

cn_ok([
    'phase' => $g['phase'],
    'runde' => (int)$g['runde'],
    'am_zug' => $g['am_zug'],
    'zug_phase' => $g['zug_phase'],
    'rest_versuche' => (int)$g['rest_versuche'],
    'hinweis' => $g['hinweis_wort'] !== null ? ['wort' => $g['hinweis_wort'], 'zahl' => (int)$g['hinweis_zahl']] : null,
    'gewinner' => $g['gewinner'],
    'mein_team' => $meinTeam,
    'bin_meister' => $binMeister,
    'spieler' => array_map(fn($s) => [
        'id' => (string)$s['discord_id'], 'name' => (string)$s['name'],
        'team' => (string)$s['team'], 'meister' => (bool)$s['meister'], 'eigene' => (string)$s['discord_id'] === $me,
    ], $spieler),
    'karten' => $karten,
    'now_ms' => (int)round(microtime(true) * 1000),
]);
