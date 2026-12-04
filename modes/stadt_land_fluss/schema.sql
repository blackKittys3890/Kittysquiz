-- Version 1.0
-- Stadt Land Fluss: Tabellen für Raum-Status, Antworten, Stimmen und Punkte.
-- Einmal auf dem Server ausführen.

CREATE TABLE IF NOT EXISTS kr_slf_game (
    room_id INT NOT NULL PRIMARY KEY,
    phase ENUM('lobby', 'schreiben', 'stopp', 'abstimmung', 'auswertung') NOT NULL DEFAULT 'lobby',
    runde INT NOT NULL DEFAULT 0,
    buchstabe CHAR(1) NULL,
    kategorien TEXT NULL,
    stopp_am DATETIME NULL,
    ende_am DATETIME NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_slf_antworten (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    runde INT NOT NULL,
    discord_id VARCHAR(32) NOT NULL,
    kat_index INT NOT NULL,
    antwort VARCHAR(80) NOT NULL,
    gueltig TINYINT(1) NOT NULL DEFAULT 0,
    punkte INT NOT NULL DEFAULT 0,
    UNIQUE KEY uq_antwort (room_id, runde, discord_id, kat_index),
    KEY idx_runde (room_id, runde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_slf_stimmen (
    antwort_id INT NOT NULL,
    discord_id VARCHAR(32) NOT NULL,
    wert TINYINT NOT NULL,
    PRIMARY KEY (antwort_id, discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_slf_punkte (
    room_id INT NOT NULL,
    discord_id VARCHAR(32) NOT NULL,
    punkte INT NOT NULL DEFAULT 0,
    PRIMARY KEY (room_id, discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Version 1.0
