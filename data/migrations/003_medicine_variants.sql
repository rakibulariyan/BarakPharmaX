-- ============================================================
-- BarakMediQ Migration 003: Medicine Variants & Batch Traceability
-- Standard MySQL 8.0 compatible (reversible via 003_medicine_variants_rollback.sql)
-- ============================================================

ALTER TABLE `medicines`
  ADD COLUMN `sku` VARCHAR(100) DEFAULT NULL AFTER `barcode`;

CREATE INDEX `idx_medicines_sku` ON `medicines` (`sku`);
CREATE INDEX `idx_medicines_generic` ON `medicines` (`generic_name`);
CREATE INDEX `idx_medicines_strength` ON `medicines` (`strength`);

ALTER TABLE `batches`
  ADD COLUMN `selling_price` DECIMAL(10,2) DEFAULT NULL AFTER `purchase_price`,
  ADD COLUMN `po_id` INT DEFAULT NULL AFTER `supplier_id`;

CREATE INDEX `idx_batches_po` ON `batches` (`po_id`);
