<?php
// Version 1.0
// Montagsmaler: Hilfsfunktionen für Runden, Begriffe, Maler-Reihenfolge, Teams und Punkte.

const MM_PUNKTE = 1;          // Punkte pro Team, das richtig rät
const MM_ZEIT_STANDARD = 60;  // Sekunden pro Runde, falls nicht eingestellt
const MM_TEAM_MIN = 2;        // Mindestens so viele Spieler pro Team

function mm_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function mm_game(int $roomId): array {
    mm_q('INSERT IGNORE INTO kr_mm_game (room_id) VALUES (?)', [$roomId]);
    return mm_q('SELECT * FROM kr_mm_game WHERE room_id = ?', [$roomId])->fetch();
}

// Vergleichsform: Groß/Klein und Leerzeichen egal
function mm_norm(string $text): string {
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)), 'UTF-8');
}

// Feste Begriffe der Sprache plus die vom Host eingegebenen Begriffe des Raums
function mm_woerter(int $roomId, string $sprache): array {
    $liste = require __DIR__ . '/mm_words.php';
    $feste = $liste[$sprache === 'en' ? 'en' : 'de'];
    $eigene = mm_q('SELECT wort FROM kr_mm_woerter WHERE room_id = ?', [$roomId])->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_unique(array_merge($feste, $eigene)));
}

// Spieler mit Team, feste Reihenfolge für die Maler-Rotation
function mm_spieler(int $roomId): array {
    return mm_q('SELECT discord_id, username, team_id, last_seen > NOW() - INTERVAL 10 SECOND AS online
        FROM kr_room_players WHERE room_id = ? AND team_id IS NOT NULL ORDER BY discord_id', [$roomId])->fetchAll();
}

function mm_maler(int $roomId, int $runde): ?string {
    $sp = mm_spieler($roomId);
    if (!$sp || $runde < 1) return null;
    return (string)$sp[($runde - 1) % count($sp)]['discord_id'];
}

// null = bereit, sonst ein Fehlercode für die Seite
function mm_teams_fehler(int $roomId): ?string {
    $teams = mm_q('SELECT id FROM kr_teams WHERE room_id = ?', [$roomId])->fetchAll(PDO::FETCH_COLUMN);
    if (count($teams) < 2) return 'teams_zu_wenig';
    foreach ($teams as $tid) {
        $n = (int)mm_q('SELECT COUNT(*) FROM kr_room_players WHERE room_id = ? AND team_id = ?', [$roomId, $tid])->fetchColumn();
        if ($n < MM_TEAM_MIN) return 'team_zu_klein';
    }
    return null;
}

// Haben alle Teams mit Spielern in dieser Runde richtig geraten?
function mm_alle_getroffen(int $roomId, int $runde): bool {
    $teams = (int)mm_q('SELECT COUNT(DISTINCT team_id) FROM kr_room_players WHERE room_id = ? AND team_id IS NOT NULL', [$roomId])->fetchColumn();
    $treffer = (int)mm_q('SELECT COUNT(*) FROM kr_mm_treffer WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
    return $teams > 0 && $treffer >= $teams;
}

// Runde beenden, nur einmal: danach ist das Wort offen
function mm_runde_ende(int $roomId): void {
    mm_q("UPDATE kr_mm_game SET phase = 'auswertung' WHERE room_id = ? AND phase = 'malen'", [$roomId]);
}
