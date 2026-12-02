-- Version 1.0
-- Werwolf: Tabellen (einmal auf dem Server ausführen)
CREATE TABLE IF NOT EXISTS kr_ww_game (
  room_id INT NOT NULL PRIMARY KEY,
  phase VARCHAR(12) NOT NULL DEFAULT 'idle',
  tag INT NOT NULL DEFAULT 0,
  nacht_modus VARCHAR(8) NOT NULL DEFAULT 'app',
  zuschauer TINYINT NOT NULL DEFAULT 1,
  letzte_tote VARCHAR(255) NOT NULL DEFAULT '',
  ausschluss VARCHAR(32) NOT NULL DEFAULT '',
  sieger VARCHAR(12) NOT NULL DEFAULT ''
);
CREATE TABLE IF NOT EXISTS kr_ww_players (
  room_id INT NOT NULL,
  discord_id VARCHAR(32) NOT NULL,
  rolle VARCHAR(12) NOT NULL,
  lebt TINYINT NOT NULL DEFAULT 1,
  hexe_heil TINYINT NOT NULL DEFAULT 1,
  hexe_gift TINYINT NOT NULL DEFAULT 1,
  PRIMARY KEY (room_id, discord_id)
);
CREATE TABLE IF NOT EXISTS kr_ww_aktionen (
  room_id INT NOT NULL,
  tag INT NOT NULL,
  discord_id VARCHAR(32) NOT NULL,
  aktion VARCHAR(12) NOT NULL,
  ziel VARCHAR(32) NULL,
  PRIMARY KEY (room_id, tag, discord_id, aktion)
);
CREATE TABLE IF NOT EXISTS kr_ww_stimmen (
  room_id INT NOT NULL,
  tag INT NOT NULL,
  discord_id VARCHAR(32) NOT NULL,
  ziel VARCHAR(32) NOT NULL,
  PRIMARY KEY (room_id, tag, discord_id)
);
