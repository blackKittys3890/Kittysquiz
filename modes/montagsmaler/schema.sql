-- Version 1.0
-- Montagsmaler: Tabellen für Runden, Striche, Rateversuche und Treffer.
-- Einmal auf dem Server ausführen.

CREATE TABLE IF NOT EXISTS kr_mm_game (
    room_id INT NOT NULL PRIMARY KEY,
    phase ENUM('lobby', 'malen', 'auswertung') NOT NULL DEFAULT 'lobby',
    runde INT NOT NULL DEFAULT 0,
    maler_id VARCHAR(32) NULL,
    wort VARCHAR(80) NULL,
    ende_am DATETIME NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_mm_striche (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    runde INT NOT NULL,
    zug TEXT NOT NULL,
    KEY idx_mm_striche (room_id, runde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_mm_chat (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    runde INT NOT NULL,
    discord_id VARCHAR(32) NOT NULL,
    name VARCHAR(100) NOT NULL DEFAULT '',
    text VARCHAR(80) NOT NULL DEFAULT '',
    treffer TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_mm_chat (room_id, runde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_mm_treffer (
    room_id INT NOT NULL,
    runde INT NOT NULL,
    team_id INT NOT NULL,
    PRIMARY KEY (room_id, runde, team_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_mm_woerter (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    wort VARCHAR(80) NOT NULL,
    KEY idx_mm_woerter (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
