<?php
// Version 1.0
// Stadt Land Fluss: Hilfsfunktionen für Buchstabe, Normalisierung, Auswertung und Punkte.

const SLF_BUCHSTABEN = 'ABCDEFGHIJKLMNOPRSTUVWZ';
const SLF_MAX_KAT = 12;
const SLF_MAX_LEN = 80;
const SLF_NACHLAUF = 10;
const SLF_PUNKTE_GUELTIG = 10;
const SLF_PUNKTE_EINZIG = 5;

function slf_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Raumstatus holen; legt ihn bei Bedarf an
function slf_game(int $roomId): array {
    slf_q('INSERT IGNORE INTO kr_slf_game (room_id) VALUES (?)', [$roomId]);
    return slf_q('SELECT * FROM kr_slf_game WHERE room_id = ?', [$roomId])->fetch();
}

function slf_kategorien(array $g): array {
    $k = json_decode((string)($g['kategorien'] ?? ''), true);
    return is_array($k) ? $k : [];
}

// Vergleichsform einer Antwort: Groß/Klein und Leerzeichen egal
function slf_norm(string $text): string {
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)), 'UTF-8');
}

function slf_startet_mit(string $antwort, string $buchstabe): bool {
    return $antwort !== '' && mb_strtoupper(mb_substr($antwort, 0, 1, 'UTF-8'), 'UTF-8') === $buchstabe;
}

// Auswertung einer Runde: gültig = passender Buchstabe und mehr Up- als Downvotes.
// Einzigartig = keine andere Antwort in derselben Kategorie ist gleich.
function slf_auswerten(int $roomId, int $runde, string $buchstabe): void {
    $rows = slf_q('SELECT a.id, a.kat_index, a.discord_id, a.antwort,
            COALESCE(SUM(CASE WHEN s.wert = 1 THEN 1 ELSE 0 END), 0) AS up,
            COALESCE(SUM(CASE WHEN s.wert = -1 THEN 1 ELSE 0 END), 0) AS down
        FROM kr_slf_antworten a
        LEFT JOIN kr_slf_stimmen s ON s.antwort_id = a.id
        WHERE a.room_id = ? AND a.runde = ?
        GROUP BY a.id, a.kat_index, a.discord_id, a.antwort', [$roomId, $runde])->fetchAll();

    $zaehl = [];
    foreach ($rows as $r) {
        $key = $r['kat_index'] . '|' . slf_norm($r['antwort']);
        $zaehl[$key] = ($zaehl[$key] ?? 0) + 1;
    }

    foreach ($rows as $r) {
        $gueltig = slf_startet_mit($r['antwort'], $buchstabe) && (int)$r['up'] > (int)$r['down'];
        $punkte = 0;
        if ($gueltig) {
            $punkte = SLF_PUNKTE_GUELTIG;
            if ($zaehl[$r['kat_index'] . '|' . slf_norm($r['antwort'])] === 1) $punkte += SLF_PUNKTE_EINZIG;
        }
        slf_q('UPDATE kr_slf_antworten SET gueltig = ?, punkte = ? WHERE id = ?', [$gueltig ? 1 : 0, $punkte, $r['id']]);
        if ($punkte > 0) {
            slf_q('INSERT INTO kr_slf_punkte (room_id, discord_id, punkte) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE punkte = punkte + VALUES(punkte)', [$roomId, $r['discord_id'], $punkte]);
        }
    }
}
