-- Version 1.0
-- Creator-Badges: Creator, Unterstützung und OG-Abzeichen.
-- Einmal auf dem Server ausführen.

CREATE TABLE IF NOT EXISTS kr_creators (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_key VARCHAR(64) NOT NULL UNIQUE,
    code VARCHAR(32) NOT NULL UNIQUE,
    name VARCHAR(60) NOT NULL DEFAULT '',
    badge_mode ENUM('vorlage', 'bild') NOT NULL DEFAULT 'vorlage',
    badge_color VARCHAR(7) NOT NULL DEFAULT '#f5a623',
    badge_text VARCHAR(4) NOT NULL DEFAULT '',
    badge_vorlage VARCHAR(20) NOT NULL DEFAULT 'stern',
    badge_bild VARCHAR(80) NULL,
    aktiv TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_creator_support (
    user_key VARCHAR(64) NOT NULL PRIMARY KEY,
    creator_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_creator_support (creator_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kr_creator_og (
    user_key VARCHAR(64) NOT NULL,
    creator_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_key, creator_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Links der Creator (ein Link je Plattform)
CREATE TABLE IF NOT EXISTS kr_creator_links (
    creator_id INT NOT NULL,
    plattform VARCHAR(20) NOT NULL,
    url VARCHAR(255) NOT NULL,
    PRIMARY KEY (creator_id, plattform)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
