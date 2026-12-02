-- Datenbankschema der Ressourcenbuchung (MySQL/MariaDB, InnoDB, utf8mb4).
-- Alle DATETIME-Werte sind in UTC gespeichert und werden in Europa/Berlin angezeigt.
-- Schema-Version 2 (src/Migrator.php, Einstellung schema_version). Dieses Schema entspricht dem Stand nach allen Migrationen.
-- Wird vom Einrichtungsdialog ausgeführt (mit dem gewählten Tabellenpräfix). Mehrfaches Ausführen ist unschädlich (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  display_name VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NULL,
  auth_epoch INT UNSIGNED NOT NULL DEFAULT 0,
  failed_logins SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS resources (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  kind ENUM('raum','fahrzeug') NOT NULL,
  short_code VARCHAR(20) NULL UNIQUE,
  icon VARCHAR(30) NOT NULL DEFAULT 'sonstiges',
  description VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Eine Serie gehört zu einer Buchungsaktion; Einzeltermine sind Serien mit einem Vorkommen.
-- Token und Kontaktdaten sind NULL bei Terminen, die ein Admin ohne Kontakt anlegt oder importiert.
CREATE TABLE IF NOT EXISTS booking_series (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  edit_token_hash CHAR(64) NULL UNIQUE,
  contact_name VARCHAR(100) NULL,
  contact_email VARCHAR(190) NULL,
  recurrence TEXT NULL,
  created_by_user INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_email (contact_email),
  FOREIGN KEY (created_by_user) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  series_id INT UNSIGNED NOT NULL,
  purpose VARCHAR(150) NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  all_day TINYINT(1) NOT NULL DEFAULT 0,
  divera_event_id BIGINT UNSIGNED NULL,
  divera_title VARCHAR(200) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_time (ends_at, starts_at),
  INDEX idx_series (series_id),
  INDEX idx_divera (divera_event_id),
  FOREIGN KEY (series_id) REFERENCES booking_series(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_resources (
  booking_id INT UNSIGNED NOT NULL,
  resource_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (booking_id, resource_id),
  INDEX idx_resource (resource_id),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  skey VARCHAR(50) PRIMARY KEY,
  svalue TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  user_id INT UNSIGNED NULL,
  actor VARCHAR(190) NOT NULL,
  action VARCHAR(50) NOT NULL,
  details TEXT NULL,
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket VARCHAR(80) NOT NULL,
  window_start INT UNSIGNED NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einmal-Links zum Vergeben eines Passworts ("Passwort vergessen" und Einladung neuer Benutzer). Nur der Hash wird gespeichert.
CREATE TABLE IF NOT EXISTS password_resets (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_user (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Abgelehnte Aufrufe der Liste (Fehlersuche bei der Embed-Prüfung), höchstens ein Eintrag pro Minute.
CREATE TABLE IF NOT EXISTS embed_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  reason VARCHAR(40) NOT NULL,
  referer_host VARCHAR(190) NULL,
  fetch_dest VARCHAR(30) NULL,
  user_agent VARCHAR(190) NULL,
  INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zwischenspeicher der Divera-Termine (nur die für die Anzeige nötigen Felder, keine Personendaten).
CREATE TABLE IF NOT EXISTS divera_events (
  divera_id BIGINT UNSIGNED PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  address VARCHAR(200) NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  all_day TINYINT(1) NOT NULL DEFAULT 0,
  fetched_at DATETIME NOT NULL,
  INDEX idx_time (ends_at, starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
