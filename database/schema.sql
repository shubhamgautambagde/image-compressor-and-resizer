-- 032 Image Compressor & Converter — MySQL 8 schema (InnoDB, utf8mb4).
-- The app also creates these tables automatically on first connection;
-- this file is the reference / manual-install version. Timestamps are UTC
-- strings written by PHP so runtime SQL stays portable with the SQLite demo.
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_admin INT NOT NULL DEFAULT 0, is_active INT NOT NULL DEFAULT 1,
  created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
  token_hash VARCHAR(64) NOT NULL, expires_at VARCHAR(19) NOT NULL,
  used_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL,
  ip VARCHAR(64) NOT NULL DEFAULT '', success INT NOT NULL DEFAULT 0,
  created_at VARCHAR(19) NOT NULL, INDEX idx_login_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor_id INT NULL,
  action VARCHAR(80) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '',
  created_at VARCHAR(19) NOT NULL, INDEX idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS images (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
  title VARCHAR(200) NOT NULL, original_name VARCHAR(255) NOT NULL DEFAULT '',
  stored_name VARCHAR(80) NOT NULL, mime VARCHAR(80) NOT NULL,
  size_bytes INT NOT NULL DEFAULT 0, width INT NOT NULL DEFAULT 0, height INT NOT NULL DEFAULT 0,
  original_size INT NOT NULL DEFAULT 0, original_width INT NOT NULL DEFAULT 0,
  original_height INT NOT NULL DEFAULT 0,
  format_out VARCHAR(10) NOT NULL DEFAULT '', quality INT NULL,
  sha256 VARCHAR(64) NOT NULL DEFAULT '',
  status VARCHAR(20) NOT NULL DEFAULT 'ready',
  expires_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL,
  INDEX idx_images_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT NULL,
  kind VARCHAR(40) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'completed',
  detail VARCHAR(255) NOT NULL DEFAULT '', image_id INT NULL,
  created_at VARCHAR(19) NOT NULL, INDEX idx_jobs_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS usage_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ip_hash VARCHAR(64) NOT NULL,
  kind VARCHAR(40) NOT NULL, created_at VARCHAR(19) NOT NULL,
  INDEX idx_usage_ip (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
