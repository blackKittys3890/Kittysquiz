-- Montagsmaler: Zähler für KI-Prüfungen (Groq) bei unklaren Schreibweisen
CREATE TABLE IF NOT EXISTS kr_mm_ki (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    runde INT NOT NULL,
    discord_id VARCHAR(190) NOT NULL,
    typ VARCHAR(10) NOT NULL,
    erstellt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mm_ki (room_id, discord_id, typ, runde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
