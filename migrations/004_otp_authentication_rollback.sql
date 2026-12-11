-- ============================================================
--  Rollback 004: Revert Email OTP Authentication Tables
--  Note: Preserves existing users table data & columns by default.
-- ============================================================

DROP TABLE IF EXISTS otp_challenges;
DROP TABLE IF EXISTS otp_rate_limits;

-- Optional (uncomment only if you explicitly want to remove user flags):
-- ALTER TABLE users
--   DROP COLUMN IF EXISTS two_factor_enabled,
--   DROP COLUMN IF EXISTS email_verified;
