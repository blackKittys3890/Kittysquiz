<?php
// Version 1.1
// 2 Wahrheiten, 1 Lüge: Tabellen und Hilfsfunktionen.

function zwl_q(string $sql, array $p = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

// Legt die Tabellen beim ersten Aufruf automatisch an
function zwl_schema(): void {
    static $fertig = false;
    if ($fertig) return;
    db()->exec("CREATE TABLE IF NOT EXISTS kr_zwl_game (
        room_id INT NOT NULL PRIMARY KEY,
        phase VARCHAR(12) NOT NULL DEFAULT 'eingabe',
        runde INT NOT NULL DEFAULT 0,
        erzaehler VARCHAR(190) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_zwl_eingaben (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        a1 VARCHAR(120) NOT NULL,
        a2 VARCHAR(120) NOT NULL,
        a3 VARCHAR(120) NOT NULL,
        luege TINYINT NOT NULL,
        gespielt TINYINT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_zwl_stimmen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        room_id INT NOT NULL,
        runde INT NOT NULL,
        waehler VARCHAR(190) NOT NULL,
        wahl TINYINT NOT NULL,
        UNIQUE KEY uq_zwl_stimme (room_id, runde, waehler)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS kr_zwl_punkte (
        room_id INT NOT NULL,
        discord_id VARCHAR(190) NOT NULL,
        punkte INT NOT NULL DEFAULT 0,
        PRIMARY KEY (room_id, discord_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $fertig = true;
}

// Spieler, die gerade aktiv sind (Anwesenheit der letzten 60 Sekunden), Bots immer dabei
function zwl_spieler(int $roomId): array {
    return zwl_q("SELECT discord_id, username FROM kr_room_players
        WHERE room_id = ? AND (discord_id LIKE 'bot\\_%' OR last_seen > NOW() - INTERVAL 60 SECOND)
        ORDER BY username", [$roomId])->fetchAll();
}

// Bots sind echte Mitspieler: sie geben Aussagen ab, erzählen und stimmen zufällig
function zwl_ist_bot(string $discordId): bool {
    return str_starts_with($discordId, 'bot_');
}
