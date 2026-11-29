-- ============================================================
-- BarakMediQ Migration 004: Modular Settings & Backup Logs
-- Reversible via 004_settings_module_rollback.sql
-- ============================================================

CREATE TABLE IF NOT EXISTS `app_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_group` VARCHAR(50) NOT NULL DEFAULT 'store',
  `setting_value` TEXT,
  `value_type` VARCHAR(20) NOT NULL DEFAULT 'string',
  `is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_by` INT DEFAULT NULL,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_app_setting_key` (`setting_key`),
  INDEX `idx_app_setting_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `backup_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `backup_type` VARCHAR(40) NOT NULL,
  `filename` VARCHAR(255) NOT NULL,
  `file_size` INT NOT NULL DEFAULT 0,
  `sha256_hash` VARCHAR(64) DEFAULT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'completed',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_bl_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
