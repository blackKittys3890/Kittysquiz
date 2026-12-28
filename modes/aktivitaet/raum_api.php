<?php
// Version 1.7
// Schnittstelle für den Activity-Raum: Status, neue Runde, Treffer vergeben, Runde beenden.
// Nur Mitglieder des Raums dürfen lesen. Nur der Host startet Runden und vergibt Treffer.
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';

// Warnungen nicht in die Antwort schreiben, sonst ist das JSON kaputt
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
// Unerwartete Fehler (z. B. fehlende Tabelle) ins Fehlerlog und als JSON melden statt leerer 500er-Seite
set_exception_handler(function (Throwable $e) {
    error_log('Aktivitaet raum_api: ' . $e->getMessage());
    http_response_code(500);
    // DEBUG: Fehlertext vorübergehend ausgeben, danach wieder entfernen
    echo json_encode(['ok' => false, 'error' => 'server', 'detail' => $e->getMessage()]);
});
$user = $_SESSION['discord_user'] ?? null;
if (!$user) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'login']); exit; }
$me = (string)$user['id'];

function rd_fail(int $status, string $error): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
}

$code = strtoupper(trim((string)($_REQUEST['code'] ?? '')));
$st = db()->prepare('SELECT id, host_id FROM kr_rooms WHERE code = ?');
$st->execute([$code]);
$room = $st->fetch();
if (!$room) rd_fail(404, 'room');
$roomId = (int)$room['id'];
$isHost = kr_room_is_host((int)$room['id'], (string)$me, (string)$room['host_id']);

$mitglied = db()->prepare('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?');
$mitglied->execute([$roomId, $me]);
if (!$isHost && !$mitglied->fetchColumn()) rd_fail(403, 'not_member');

$aktion = (string)($_REQUEST['action'] ?? 'state');

// Bei jeder Abfrage merken wir uns, dass der Spieler gerade im Raum ist
db()->prepare('UPDATE kr_room_players SET last_seen = NOW() WHERE room_id = ? AND discord_id = ?')->execute([$roomId, $me]);

if ($aktion === 'new' || $aktion === 'guess' || $aktion === 'end') {
    if (!$isHost) rd_fail(403, 'host_only');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') rd_fail(405, 'post');
}

if ($aktion === 'new') {
    // Spieler, die in den letzten 30 Minuten aktiv waren
    $st = db()->prepare('SELECT discord_id, username FROM kr_room_players WHERE room_id = ? AND last_seen > NOW() - INTERVAL 10 SECOND');
    $st->execute([$roomId]);
    $spieler = $st->fetchAll();
    if (count($spieler) < 2) rd_fail(400, 'players');

    $alt = db()->prepare('SELECT zeichner FROM kr_aktivitaet_state WHERE room_id = ?');
    $alt->execute([$roomId]);
    $letzter = (string)$alt->fetchColumn();
    $kandidaten = array_values(array_filter($spieler, fn($p) => (string)$p['discord_id'] !== $letzter));
    if (!$kandidaten) $kandidaten = $spieler;
    $zeichner = $kandidaten[array_rand($kandidaten)];

    // Begriff: aus Activity-Kategorien des Hosts oder geteilten
    $st = db()->prepare("SELECT q.id, q.answer, q.tabu FROM kr_questions q
        JOIN kr_categories c ON c.id = q.category_id
        WHERE c.modus = 'aktivitaet' AND (c.owner_id = ? OR c.geteilt = 1) AND q.answer <> ''
        ORDER BY RAND() LIMIT 1");
    $st->execute([$me]);
    $begriff = $st->fetch();
    if (!$begriff) {
        // Standard-Begriffe, wenn der Host noch keine eigenen Activity-Begriffe hat
        $standard = ['Katze', 'Regenschirm', 'Pizza', 'Fahrrad', 'Schneemann', 'Leuchtturm', 'Gitarre', 'Pinguin',
            'Sonnenblume', 'Rakete', 'Schlüssel', 'Eisbecher', 'Taucherbrille', 'Zauberer', 'Hamster', 'Regenbogen'];
        $begriff = ['id' => null, 'answer' => $standard[array_rand($standard)], 'tabu' => null];
    }

    // Zufällige Spielart: Zeichnen, Pantomime oder Tabu
    $arten = ['zeichnen', 'pantomime', 'tabu'];
    $spielart = $arten[array_rand($arten)];
    $tabuWoerter = $begriff['tabu'] ? (string)$begriff['tabu'] : null;
    if ($spielart === 'tabu' && !$tabuWoerter) {
        // Keine Verbotswörter beim Begriff hinterlegt: drei zufällige aus einer festen Liste
        $pool = array_values(array_diff(['Haus', 'Auto', 'Hund', 'Baum', 'Wasser', 'Sonne', 'Essen', 'Kind', 'Spiel', 'Farbe', 'Stadt', 'Blume', 'Buch', 'Schule'], [(string)$begriff['answer']]));
        shuffle($pool);
        $tabuWoerter = implode(',', array_slice($pool, 0, 3));
    }
    if ($spielart !== 'tabu') $tabuWoerter = null;

    $runde = (int)db()->query('SELECT COALESCE(MAX(runde), 0) FROM kr_aktivitaet_state WHERE room_id = ' . $roomId)->fetchColumn() + 1;
    db()->prepare('INSERT INTO kr_aktivitaet_state (room_id, zeichner, zeichner_name, begriff_id, begriff, tabu, spielart, runde, beendet, gestartet)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())
        ON DUPLICATE KEY UPDATE zeichner = VALUES(zeichner), zeichner_name = VALUES(zeichner_name), begriff_id = VALUES(begriff_id),
        begriff = VALUES(begriff), tabu = VALUES(tabu), spielart = VALUES(spielart), runde = VALUES(runde), beendet = 0, gestartet = NOW()')
        ->execute([$roomId, (string)$zeichner['discord_id'], (string)$zeichner['username'], $begriff['id'] === null ? null : (int)$begriff['id'],
            (string)$begriff['answer'], $tabuWoerter, $spielart, $runde]);
    foreach ($spieler as $p) {
        db()->prepare('INSERT IGNORE INTO kr_aktivitaet_punkte (room_id, discord_id, punkte) VALUES (?, ?, 0)')
            ->execute([$roomId, (string)$p['discord_id']]);
    }
}
elseif ($aktion === 'guess') {
    $ratender = (string)($_POST['discord_id'] ?? '');
    $st = db()->prepare('SELECT zeichner, beendet FROM kr_aktivitaet_state WHERE room_id = ?');
    $st->execute([$roomId]);
    $runde = $st->fetch();
    if (!$runde || (int)$runde['beendet'] === 1) rd_fail(400, 'no_round');
    if ($ratender === '' || $ratender === (string)$runde['zeichner']) rd_fail(400, 'guesser');
    $ok = db()->prepare('SELECT 1 FROM kr_room_players WHERE room_id = ? AND discord_id = ?');
    $ok->execute([$roomId, $ratender]);
    if (!$ok->fetchColumn()) rd_fail(400, 'guesser');
    // Ein Treffer: der Ratende bekommt 2 Punkte, der Zeichnende 1 Punkt
    db()->prepare('UPDATE kr_aktivitaet_punkte SET punkte = punkte + 2 WHERE room_id = ? AND discord_id = ?')->execute([$roomId, $ratender]);
    db()->prepare('UPDATE kr_aktivitaet_punkte SET punkte = punkte + 1 WHERE room_id = ? AND discord_id = ?')->execute([$roomId, (string)$runde['zeichner']]);
    db()->prepare('UPDATE kr_aktivitaet_state SET beendet = 1 WHERE room_id = ?')->execute([$roomId]);
}
elseif ($aktion === 'end') {
    db()->prepare('UPDATE kr_aktivitaet_state SET beendet = 1 WHERE room_id = ?')->execute([$roomId]);
}

// Status für alle Mitglieder
$st = db()->prepare('SELECT s.*, TIMESTAMPDIFF(SECOND, s.gestartet, NOW()) AS vergangen FROM kr_aktivitaet_state s WHERE s.room_id = ?');
$st->execute([$roomId]);
$runde = $st->fetch() ?: null;

$st = db()->prepare('SELECT rp.discord_id, rp.username, COALESCE(p.punkte, 0) AS punkte,
        rp.last_seen > NOW() - INTERVAL 10 SECOND AS online
    FROM kr_room_players rp
    LEFT JOIN kr_aktivitaet_punkte p ON p.room_id = rp.room_id AND p.discord_id COLLATE utf8mb4_unicode_ci = rp.discord_id COLLATE utf8mb4_unicode_ci
    WHERE rp.room_id = ? AND rp.last_seen > NOW() - INTERVAL 10 SECOND
    ORDER BY punkte DESC, rp.username');
$st->execute([$roomId]);
$spieler = [];
foreach ($st->fetchAll() as $p) {
    $spieler[] = ['id' => (string)$p['discord_id'], 'name' => (string)$p['username'], 'punkte' => (int)$p['punkte'], 'online' => (bool)$p['online']];
}

$ausgabe = ['ok' => true, 'host' => $isHost, 'spieler' => $spieler, 'runde' => null];
if ($runde) {
    $zeichnet = (string)$runde['zeichner'] === $me;
    $vorbei = (int)$runde['beendet'] === 1;
    $ausgabe['runde'] = [
        'nr' => (int)$runde['runde'],
        'spielart' => (string)($runde['spielart'] ?? 'zeichnen'),
        'zeichner_id' => (string)$runde['zeichner'],
        'zeichner_name' => (string)$runde['zeichner_name'],
        'beendet' => $vorbei,
        // Begriff sehen nur der Zeichnende, und alle nach Ende der Runde
        'begriff' => ($zeichnet || $vorbei) ? (string)$runde['begriff'] : null,
        'tabu' => ($zeichnet && $runde['tabu']) ? array_values(array_filter(explode(',', (string)$runde['tabu']))) : [],
        'ich_zeichne' => $zeichnet,
        // Restzeit in Sekunden, auf dem Server berechnet (60 Sekunden pro Runde)
        'restzeit' => $vorbei ? 0 : max(0, 60 - (int)$runde['vergangen']),
    ];
}
echo json_encode($ausgabe, JSON_UNESCAPED_UNICODE);
// Version 1.0
