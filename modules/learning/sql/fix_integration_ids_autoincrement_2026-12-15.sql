-- ============================================================================
-- Fix: ld_integration_event.id and ld_integration_log.id lack AUTO_INCREMENT
-- in the shipped schema, so IntegrationLog inserts fail silently:
--   * markProcessed() inserts implicit id=0 once; every later processed-mark
--     collides on the PRIMARY KEY and is skipped by INSERT IGNORE, breaking
--     inbound idempotency (duplicate retries are re-processed).
--   * logCall() inserts are rejected and only logged to the PHP error log.
-- Apply once via Admin > Moderation > Export LD Database > Step 1 (confirm),
-- or mysql CLI, after a full backup. Safe on tables that already contain
-- rows (existing ids are preserved; the counter continues from MAX(id)).
-- NOTE: 15 other tables share the same missing-AUTO_INCREMENT pattern
-- (ld_rating, ld_skill, ld_grade, ...). They are intentionally NOT altered
-- here; audit each table's insert paths before changing them.
-- ============================================================================
SET NAMES utf8mb4;

ALTER TABLE `ld_integration_event`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;

ALTER TABLE `ld_integration_log`
  MODIFY `id` int(10) unsigned NOT NULL AUTO_INCREMENT;
