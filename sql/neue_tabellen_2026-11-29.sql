-- KittysQuiz: neue Tabellen (einmalig ausführen)
-- Version 1.0

CREATE TABLE IF NOT EXISTS kr_rate_limit (
  bucket VARCHAR(190) NOT NULL PRIMARY KEY,
  zaehler INT NOT NULL DEFAULT 0,
  fenster_start DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_referrals (
  code CHAR(8) NOT NULL PRIMARY KEY,
  owner_key VARCHAR(190) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_referral_uses (
  referred_key VARCHAR(190) NOT NULL PRIMARY KEY,
  referrer_key VARCHAR(190) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  credited_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_premium (
  user_key VARCHAR(190) NOT NULL PRIMARY KEY,
  premium_until DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_achievements (
  user_key VARCHAR(190) NOT NULL,
  code VARCHAR(40) NOT NULL,
  earned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_key, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_advent_claims (
  user_key VARCHAR(190) NOT NULL,
  jahr SMALLINT NOT NULL,
  tag TINYINT NOT NULL,
  claimed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_key, jahr, tag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_user_badges (
  user_key VARCHAR(190) NOT NULL,
  badge_code VARCHAR(40) NOT NULL,
  earned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_key, badge_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Version 1.0

-- Wochen-Herausforderungen (Zeitstempel für die Quiz-Antworten)
ALTER TABLE kr_quiz_answers ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP;

CREATE TABLE IF NOT EXISTS kr_weekly_done (
  user_key VARCHAR(190) NOT NULL,
  challenge VARCHAR(40) NOT NULL,
  woche DATETIME NOT NULL,
  PRIMARY KEY (user_key, challenge, woche)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Version 1.1

-- Profilfarbe für den Verlauf auf dem Profil
ALTER TABLE kr_profiles ADD COLUMN profil_farbe VARCHAR(7) NULL;
-- Version 1.2

-- Fragepakete: Freigabe, Tags und „Funktioniert gut“
ALTER TABLE kr_categories ADD COLUMN geteilt TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN tags VARCHAR(200) NULL;
CREATE TABLE IF NOT EXISTS kr_pack_feedback (
  category_id INT NOT NULL,
  user_key VARCHAR(190) NOT NULL,
  PRIMARY KEY (category_id, user_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Aktivitäts-Modus: Tabu-Wörter je Frage
ALTER TABLE kr_questions ADD COLUMN tabu VARCHAR(300) NULL;

-- Zweite Profilfarbe (Premium)
ALTER TABLE kr_profiles ADD COLUMN profil_farbe2 VARCHAR(7) NULL;

-- Modus je Kategorie (Quiz, Punkte, Höher oder tiefer, Aktivität)
ALTER TABLE kr_categories ADD COLUMN modus VARCHAR(30) NOT NULL DEFAULT 'quiz';
CREATE TABLE IF NOT EXISTS kr_aktivitaet_state (
  room_id INT NOT NULL PRIMARY KEY,
  zeichner VARCHAR(190) NOT NULL,
  zeichner_name VARCHAR(190) NULL,
  begriff_id INT NULL,
  begriff VARCHAR(300) NOT NULL,
  tabu VARCHAR(300) NULL,
  runde INT NOT NULL DEFAULT 1,
  beendet TINYINT(1) NOT NULL DEFAULT 0,
  gestartet DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Falls die Tabelle schon existiert (ohne gestartet), einmalig ausführen:
-- ALTER TABLE kr_aktivitaet_state ADD COLUMN gestartet DATETIME NULL;
-- Bei abweichender Sortierung einmalig ausführen:
-- ALTER TABLE kr_aktivitaet_state CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- ALTER TABLE kr_aktivitaet_punkte CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS kr_aktivitaet_punkte (
  room_id INT NOT NULL,
  discord_id VARCHAR(190) NOT NULL,
  punkte INT NOT NULL DEFAULT 0,
  PRIMARY KEY (room_id, discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Eigene Abzeichen (Admin legt sie an und vergibt sie)
CREATE TABLE IF NOT EXISTS kr_badge_defs (
  code VARCHAR(40) NOT NULL PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  icon VARCHAR(8) NOT NULL DEFAULT '🏷️'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Höher oder tiefer im Raum
CREATE TABLE IF NOT EXISTS kr_hl_state (
  room_id INT NOT NULL PRIMARY KEY,
  runde INT NOT NULL DEFAULT 1,
  a_name VARCHAR(200) NOT NULL,
  a_bild VARCHAR(300) NULL,
  a_herzen INT NOT NULL,
  b_name VARCHAR(200) NOT NULL,
  b_bild VARCHAR(300) NULL,
  b_herzen INT NOT NULL,
  aufgedeckt TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_hl_tipps (
  room_id INT NOT NULL,
  runde INT NOT NULL,
  discord_id VARCHAR(190) NOT NULL,
  wahl VARCHAR(10) NOT NULL,
  PRIMARY KEY (room_id, runde, discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_hl_punkte (
  room_id INT NOT NULL,
  discord_id VARCHAR(190) NOT NULL,
  punkte INT NOT NULL DEFAULT 0,
  PRIMARY KEY (room_id, discord_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Timer im Aktivitäts-Raum: Startzeit der Runde
ALTER TABLE kr_aktivitaet_state ADD COLUMN gestartet DATETIME NULL;

-- Punkteverlauf des Punkte-Spielfelds (für die Statistik)
CREATE TABLE IF NOT EXISTS kr_board_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    team_id INT NOT NULL,
    delta INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_board_log_room (room_id),
    INDEX idx_board_log_team (team_id)
);

-- Eingeschult-Kategorien (Kl. N · Fach) bekommen den Modus „eingestuhlt“ (einmalig)
UPDATE kr_categories SET modus = 'eingestuhlt' WHERE name LIKE 'Kl. %' AND modus = 'quiz';

-- Namensschilder (Zeichnung) je Raum und Spieler
CREATE TABLE IF NOT EXISTS kr_ei_schild (
    room_id INT NOT NULL,
    discord_id VARCHAR(190) NOT NULL,
    data MEDIUMTEXT NOT NULL,
    PRIMARY KEY (room_id, discord_id)
);

-- Activity: Spielart pro Runde (Zeichnen, Pantomime, Tabu). Einmalig ausführen:
-- ALTER TABLE kr_aktivitaet_state ADD COLUMN spielart VARCHAR(20) NULL;
