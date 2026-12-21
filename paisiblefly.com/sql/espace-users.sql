-- Espace utilisateur Paisible Fly
-- À exécuter dans phpMyAdmin si vous passez MySQL (config.php → db.driver = mysql).
-- Avec SQLite (défaut Hostinger sans MySQL), les tables sont créées automatiquement.

CREATE TABLE IF NOT EXISTS pf_espace_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nom VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  telephone VARCHAR(40) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at DATETIME DEFAULT NULL,
  last_login_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL,
  oauth_provider VARCHAR(32) DEFAULT NULL,
  oauth_id VARCHAR(190) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_espace_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pf_espace_pending (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  purpose VARCHAR(16) NOT NULL,
  email VARCHAR(190) NOT NULL,
  nom VARCHAR(120) DEFAULT NULL,
  telephone VARCHAR(40) DEFAULT NULL,
  password_hash VARCHAR(255) DEFAULT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_espace_pending_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pf_espace_reset (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_espace_reset_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
