-- ============================================================
-- BarakMediQ Migration 005: Medicine Soft Delete (Trash)
-- Reversible via 005_medicines_soft_delete_rollback.sql
-- ============================================================

ALTER TABLE `medicines`
  ADD COLUMN `deleted_at` DATETIME DEFAULT NULL AFTER `updated_at`;

CREATE INDEX `idx_medicines_deleted_at` ON `medicines` (`deleted_at`);
