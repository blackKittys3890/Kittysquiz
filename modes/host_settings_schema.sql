-- Version 1.0
-- Runden-Regeln je Raum (Host-Menü). Einmal auf dem Server ausführen.
CREATE TABLE IF NOT EXISTS kr_room_settings (
    room_id INT NOT NULL,
    skey VARCHAR(32) NOT NULL,
    sval INT NULL,
    pval INT NULL,
    PRIMARY KEY (room_id, skey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
