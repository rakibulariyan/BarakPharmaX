-- Rollback for 005_medicines_soft_delete.sql
DROP INDEX `idx_medicines_deleted_at` ON `medicines`;
ALTER TABLE `medicines` DROP COLUMN `deleted_at`;
