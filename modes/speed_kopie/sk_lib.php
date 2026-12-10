<?php
// Version 1.0
// Speed-Kopie: Tabellen und Rundenlogik. Alle kopieren dasselbe Motiv in 30 Sekunden, danach wird abgestimmt.

function sk_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

const SK_MALZEIT_MS = 30000;
const SK_NACHFRIST_MS = 3000;
const SK_MAX_BILD = 400000;
const SK_MOTIVE = 8;

function sk_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sk_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'aus',
        runde INT NOT NULL DEFAULT 0,
        motiv INT NOT NULL DEFAULT 0,
        ende_ms BIGINT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sk_teilnehmer (
        room_id INT NOT NULL,
        runde INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        PRIMARY KEY (room_id, runde, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sk_kopien (
        room_id INT NOT NULL,
        runde INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        bild MEDIUMTEXT NOT NULL,
        PRIMARY KEY (room_id, runde, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_sk_stimmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        waehler VARCHAR(190) NOT NULL,
        ziel VARCHAR(190) NOT NULL,
        UNIQUE KEY uq_sk_stimme (room_id, runde, waehler)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

function sk_zeit_ms(): int {
    return (int)round(microtime(true) * 1000);
}

// Anonymes Kennzeichen einer Kopie, stabil für diese Runde
function sk_token(int $rid, int $runde, string $discordId): string {
    return substr(sha1($rid . '|' . $runde . '|' . $discordId), 0, 12);
}

function sk_spieler(int $roomId): array {
    return sk_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND last_seen > NOW() - INTERVAL 60 SECOND AND discord_id NOT LIKE 'bot\\_%'
        ORDER BY username", [$roomId])->fetchAll();
}

function sk_neue_runde(int $roomId): bool {
    $spieler = sk_spieler($roomId);
    if (count($spieler) < 3) return false;
    $runde = (int)sk_q('SELECT runde FROM kr_sk_game WHERE room_id = ?', [$roomId])->fetchColumn() + 1;
    foreach ($spieler as $p) {
        sk_q('INSERT INTO kr_sk_teilnehmer (room_id, runde, discord_id) VALUES (?, ?, ?)', [$roomId, $runde, (string)$p['discord_id']]);
    }
    sk_q("UPDATE kr_sk_game SET phase = 'malen', runde = ?, motiv = ?, ende_ms = ? WHERE room_id = ?",
        [$runde, random_int(0, SK_MOTIVE - 1), sk_zeit_ms() + SK_MALZEIT_MS, $roomId]);
    return true;
}

// Malphase beenden, sobald alle fertig sind oder die Zeit inklusive Nachfrist um ist
function sk_pruefe(int $roomId): void {
    $g = sk_q('SELECT phase, runde, ende_ms FROM kr_sk_game WHERE room_id = ?', [$roomId])->fetch();
    if (!$g || $g['phase'] !== 'malen') return;
    $runde = (int)$g['runde'];
    $teilnehmer = (int)sk_q('SELECT COUNT(*) FROM kr_sk_teilnehmer WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
    $kopien = (int)sk_q('SELECT COUNT(*) FROM kr_sk_kopien WHERE room_id = ? AND runde = ?', [$roomId, $runde])->fetchColumn();
    if ($kopien < $teilnehmer && sk_zeit_ms() <= (int)$g['ende_ms'] + SK_NACHFRIST_MS) return;
    sk_q("UPDATE kr_sk_game SET phase = 'vote' WHERE room_id = ? AND phase = 'malen'", [$roomId]);
}

function sk_auszaehlen(int $roomId): void {
    sk_q("UPDATE kr_sk_game SET phase = 'ende' WHERE room_id = ? AND phase = 'vote'", [$roomId]);
}
