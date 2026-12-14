-- ============================================================
--  Migration 005: Company Management, Contact Info, GSTIN,
--                 Duplicate Decisions & Merge History
--  Non-destructive, idempotent on MariaDB 10+.
-- ============================================================

-- 1. Extend existing `parties` table safely without dropping data
ALTER TABLE parties
  MODIFY COLUMN phone VARCHAR(30) NULL DEFAULT NULL,
  MODIFY COLUMN email VARCHAR(254) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS gst_no VARCHAR(15) NULL DEFAULT NULL AFTER email,
  ADD COLUMN IF NOT EXISTS is_merged TINYINT(1) NOT NULL DEFAULT 0 AFTER gst_no,
  ADD COLUMN IF NOT EXISTS merged_into_id INT UNSIGNED NULL DEFAULT NULL AFTER is_merged,
  ADD COLUMN IF NOT EXISTS merged_at DATETIME NULL DEFAULT NULL AFTER merged_into_id,
  ADD COLUMN IF NOT EXISTS merged_by INT UNSIGNED NULL DEFAULT NULL AFTER merged_at,
  ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at;

CREATE INDEX IF NOT EXISTS idx_parties_active_name ON parties (is_merged, name(100));
CREATE INDEX IF NOT EXISTS idx_parties_gst ON parties (gst_no);
CREATE INDEX IF NOT EXISTS idx_parties_email ON parties (email(100));
CREATE INDEX IF NOT EXISTS idx_parties_phone ON parties (phone);
CREATE INDEX IF NOT EXISTS idx_parties_merged_into ON parties (merged_into_id);

-- 2. Admin-only persisted duplicate pair review decisions
--    Canonical ordering enforced by caller: company_a_id < company_b_id
CREATE TABLE IF NOT EXISTS company_duplicate_decisions (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_a_id   INT UNSIGNED NOT NULL,
  company_b_id   INT UNSIGNED NOT NULL,
  status         ENUM('ignored', 'kept_separate') NOT NULL,
  confidence     VARCHAR(20) NULL DEFAULT NULL,
  reason         VARCHAR(255) NULL DEFAULT NULL,
  pair_signature CHAR(64) NOT NULL,
  decided_by     INT UNSIGNED NULL DEFAULT NULL,
  decided_at     DATETIME NOT NULL,
  UNIQUE KEY uk_dup_pair (company_a_id, company_b_id),
  INDEX idx_dup_status (status),
  INDEX idx_dup_decided_at (decided_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Admin-only company merge audit & snapshot history
CREATE TABLE IF NOT EXISTS company_merge_history (
  id                       BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_company_id        INT UNSIGNED NOT NULL,
  source_company_name      VARCHAR(200) NOT NULL,
  target_company_id        INT UNSIGNED NOT NULL,
  target_company_name      VARCHAR(200) NOT NULL,
  source_snapshot_json     LONGTEXT NOT NULL,
  target_before_json       LONGTEXT NOT NULL,
  target_after_json        LONGTEXT NOT NULL,
  moved_certificates_count INT UNSIGNED NOT NULL DEFAULT 0,
  gst_conflict_acknowledged TINYINT(1) NOT NULL DEFAULT 0,
  merged_by                INT UNSIGNED NULL DEFAULT NULL,
  merged_by_label          VARCHAR(180) NULL DEFAULT NULL,
  ip_address               VARCHAR(45) NOT NULL,
  created_at               DATETIME NOT NULL,
  INDEX idx_cmh_source (source_company_id),
  INDEX idx_cmh_target (target_company_id),
  INDEX idx_cmh_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
