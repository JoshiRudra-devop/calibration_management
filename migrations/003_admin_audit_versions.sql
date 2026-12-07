-- ============================================================
--  Migration 003: Admin Activity Logs (IP/Device/Location)
--                 & Certificate Version History / Rollback
-- ============================================================

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS last_login_ip VARCHAR(45) NULL,
  ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS last_login_device VARCHAR(180) NULL,
  ADD COLUMN IF NOT EXISTS last_login_location VARCHAR(180) NULL,
  ADD COLUMN IF NOT EXISTS last_seen_ip VARCHAR(45) NULL,
  ADD COLUMN IF NOT EXISTS last_seen_at DATETIME NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS audit_logs (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NULL,
  user_label    VARCHAR(180) NULL,
  ip_address    VARCHAR(45) NOT NULL,
  forwarded_for VARCHAR(255) NULL,
  user_agent    VARCHAR(255) NULL,
  device_info   VARCHAR(180) NULL,
  location_ref  VARCHAR(180) NULL,
  action        VARCHAR(80) NOT NULL,
  entity_type   VARCHAR(50) NULL,
  entity_id     VARCHAR(60) NULL,
  summary       VARCHAR(255) NULL,
  details       LONGTEXT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_audit_user (user_id),
  INDEX idx_audit_ip (ip_address),
  INDEX idx_audit_action (action),
  INDEX idx_audit_entity (entity_type, entity_id),
  INDEX idx_audit_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS certificate_versions (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  certificate_id   INT UNSIGNED NOT NULL,
  cert_number      VARCHAR(30) NOT NULL,
  party_name       VARCHAR(200) NULL,
  instrument_label VARCHAR(150) NULL,
  event_type       ENUM('before_update','before_delete','before_rollback') NOT NULL,
  snapshot_json    LONGTEXT NOT NULL,
  changed_by       INT UNSIGNED NULL,
  changed_by_label VARCHAR(180) NULL,
  ip_address       VARCHAR(45) NOT NULL,
  device_info      VARCHAR(180) NULL,
  location_ref     VARCHAR(180) NULL,
  created_at       DATETIME NOT NULL,
  INDEX idx_cv_cert_id (certificate_id),
  INDEX idx_cv_cert_no (cert_number),
  INDEX idx_cv_event (event_type),
  INDEX idx_cv_created (created_at)
) ENGINE=InnoDB;
