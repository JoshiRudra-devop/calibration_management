-- ============================================================
--  Migration 004: Email OTP Authentication & Rate Limiting
--  Safe to execute multiple times (idempotent on MariaDB 10+).
--  All timestamps in otp_challenges & otp_rate_limits are UTC.
-- ============================================================

-- 1. Ensure user email verification & 2FA flags exist on `users`
--    Note: email_verified defaults to 0 (unverified) so existing
--    unverified addresses are never silently treated as verified.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER email,
  ADD COLUMN IF NOT EXISTS two_factor_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER email_verified;

-- 2. Dedicated OTP challenges table (single-use, HMAC-SHA256 hashed, UTC expiry)
CREATE TABLE IF NOT EXISTS otp_challenges (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        INT UNSIGNED NOT NULL,
  challenge_id   CHAR(64) NOT NULL,
  email          VARCHAR(150) NOT NULL,
  otp_hash       CHAR(64) NOT NULL,
  ip_address     VARCHAR(45) NOT NULL,
  user_agent     VARCHAR(255) NULL,
  expires_at     DATETIME NOT NULL,
  attempts       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  max_attempts   TINYINT UNSIGNED NOT NULL DEFAULT 5,
  last_resent_at DATETIME NULL DEFAULT NULL,
  resend_count   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  consumed_at    DATETIME NULL DEFAULT NULL,
  invalidated_at DATETIME NULL DEFAULT NULL,
  created_at     DATETIME NOT NULL,
  UNIQUE KEY uk_otp_challenge_id (challenge_id),
  INDEX idx_otp_user_active (user_id, consumed_at, invalidated_at, expires_at),
  INDEX idx_otp_expires (expires_at),
  INDEX idx_otp_created (created_at),
  INDEX idx_otp_ip_created (ip_address, created_at),
  CONSTRAINT fk_otp_challenges_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Persistent DB-backed rate-limiting table (account + IP windows in UTC)
CREATE TABLE IF NOT EXISTS otp_rate_limits (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rl_key       VARCHAR(128) NOT NULL,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  window_start DATETIME NOT NULL,
  locked_until DATETIME NULL DEFAULT NULL,
  updated_at   DATETIME NOT NULL,
  UNIQUE KEY uk_otp_rl_key (rl_key),
  INDEX idx_otp_rl_window (window_start),
  INDEX idx_otp_rl_locked (locked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
