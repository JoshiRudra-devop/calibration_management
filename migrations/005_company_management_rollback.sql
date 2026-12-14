-- ============================================================
--  Rollback 005: Company Management Enhancement
--  Preserves all existing `parties` and `certificates` rows.
-- ============================================================

DROP TABLE IF EXISTS company_duplicate_decisions;
DROP TABLE IF EXISTS company_merge_history;

-- Optional: only uncomment if explicitly rolling back `parties` columns
-- (Do NOT run if production records rely on GST/merge metadata):
-- ALTER TABLE parties
--   DROP INDEX IF EXISTS idx_parties_active_name,
--   DROP INDEX IF EXISTS idx_parties_gst,
--   DROP INDEX IF EXISTS idx_parties_email,
--   DROP INDEX IF EXISTS idx_parties_phone,
--   DROP INDEX IF EXISTS idx_parties_merged_into,
--   DROP COLUMN IF EXISTS updated_at,
--   DROP COLUMN IF EXISTS merged_by,
--   DROP COLUMN IF EXISTS merged_at,
--   DROP COLUMN IF EXISTS merged_into_id,
--   DROP COLUMN IF EXISTS is_merged,
--   DROP COLUMN IF EXISTS gst_no;
