-- Rollback for Migration 003: Medicine Variants (MySQL 8.0)
DROP INDEX `idx_batches_po` ON `batches`;
ALTER TABLE `batches`
  DROP COLUMN `po_id`,
  DROP COLUMN `selling_price`;

DROP INDEX `idx_medicines_strength` ON `medicines`;
DROP INDEX `idx_medicines_generic` ON `medicines`;
DROP INDEX `idx_medicines_sku` ON `medicines`;
ALTER TABLE `medicines`
  DROP COLUMN `sku`;
