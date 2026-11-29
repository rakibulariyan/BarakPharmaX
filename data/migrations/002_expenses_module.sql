-- ============================================================
-- BarakMediQ Migration 002: Expenditure / Operating Expense Module
-- Safe, idempotent, reversible (see 002_expenses_module_rollback.sql)
-- ============================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `expense_categories` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_exp_cat_slug` (`slug`),
  INDEX `idx_exp_cat_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expenses` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `expense_no` VARCHAR(40) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `category_id` INT NOT NULL,
  `description` TEXT,
  `expense_date` DATE NOT NULL,
  `due_date` DATE DEFAULT NULL,
  `reference_no` VARCHAR(100) DEFAULT NULL,
  `payee_name` VARCHAR(255) DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'cash',
  `payment_account` VARCHAR(120) DEFAULT NULL,
  `payment_status` VARCHAR(30) NOT NULL DEFAULT 'pending_approval',
  `approval_status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `approved_by` INT DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `recurring_id` INT DEFAULT NULL,
  `recurrence_period` VARCHAR(30) DEFAULT NULL,
  `ledger_posted` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` TEXT,
  `created_by` INT NOT NULL DEFAULT 0,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_expenses_no` (`expense_no`),
  UNIQUE KEY `uq_exp_rec_period` (`recurring_id`, `recurrence_period`),
  INDEX `idx_exp_date` (`expense_date`),
  INDEX `idx_exp_cat` (`category_id`),
  INDEX `idx_exp_status` (`payment_status`),
  INDEX `idx_exp_app` (`approval_status`),
  INDEX `idx_exp_payee` (`payee_name`),
  CONSTRAINT `fk_exp_category` FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expense_payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `expense_id` INT NOT NULL,
  `payment_date` DATE NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_method` VARCHAR(40) NOT NULL,
  `payment_account` VARCHAR(120) DEFAULT NULL,
  `reference_no` VARCHAR(100) DEFAULT NULL,
  `entry_type` VARCHAR(20) NOT NULL DEFAULT 'payment',
  `notes` VARCHAR(255) DEFAULT NULL,
  `ledger_ref` VARCHAR(60) DEFAULT NULL,
  `created_by` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_ep_exp` (`expense_id`),
  INDEX `idx_ep_date` (`payment_date`),
  CONSTRAINT `fk_ep_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expense_ledger_entries` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `expense_id` INT NOT NULL,
  `payment_id` INT DEFAULT NULL,
  `entry_date` DATE NOT NULL,
  `entry_kind` VARCHAR(30) NOT NULL,
  `account_name` VARCHAR(100) NOT NULL,
  `debit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `credit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `reference_no` VARCHAR(80) NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_by` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_ele_pay_kind` (`payment_id`, `entry_kind`),
  INDEX `idx_ele_exp` (`expense_id`),
  INDEX `idx_ele_date` (`entry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `recurring_expenses` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `category_id` INT NOT NULL,
  `description` TEXT,
  `payee_name` VARCHAR(255) DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'bank_transfer',
  `payment_account` VARCHAR(120) DEFAULT NULL,
  `frequency` VARCHAR(20) NOT NULL DEFAULT 'monthly',
  `start_date` DATE NOT NULL,
  `end_date` DATE DEFAULT NULL,
  `next_due_date` DATE NOT NULL,
  `auto_status` VARCHAR(30) NOT NULL DEFAULT 'pending_approval',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active',
  `last_generated_at` DATETIME DEFAULT NULL,
  `created_by` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_rec_status_due` (`status`, `next_due_date`),
  CONSTRAINT `fk_rec_category` FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expense_attachments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `expense_id` INT NOT NULL,
  `original_name` VARCHAR(255) NOT NULL,
  `stored_name` VARCHAR(255) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `file_size` INT NOT NULL DEFAULT 0,
  `uploaded_by` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_ea_exp` (`expense_id`),
  CONSTRAINT `fk_ea_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `expense_approval_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `expense_id` INT NOT NULL,
  `action` VARCHAR(40) NOT NULL,
  `from_status` VARCHAR(30) DEFAULT NULL,
  `to_status` VARCHAR(30) DEFAULT NULL,
  `remarks` VARCHAR(255) DEFAULT NULL,
  `actor_id` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_eal_exp` (`expense_id`),
  CONSTRAINT `fk_eal_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed 14 Default Operating Expense Categories
INSERT IGNORE INTO `expense_categories` (`name`, `slug`, `description`, `is_default`, `is_active`) VALUES
('Shop Rent', 'shop-rent', 'Monthly pharmacy premises rent and lease', 1, 1),
('Electricity', 'electricity', 'Power and electricity utility bills', 1, 1),
('Water', 'water', 'Water supply and sanitation charges', 1, 1),
('Internet and Telephone', 'internet-and-telephone', 'Broadband, fiber, and phone bills', 1, 1),
('Employee Salary', 'employee-salary', 'Staff payroll and pharmacist salaries', 1, 1),
('Staff Allowances', 'staff-allowances', 'Overtime, travel, and meal allowances', 1, 1),
('Transportation', 'transportation', 'Local delivery, courier, and freight', 1, 1),
('Maintenance and Repairs', 'maintenance-and-repairs', 'AC, refrigerator, printer, and shop repairs', 1, 1),
('Office Supplies', 'office-supplies', 'Paper rolls, stationery, printer toner, bags', 1, 1),
('Software and Subscriptions', 'software-and-subscriptions', 'POS, cloud backup, and software licenses', 1, 1),
('Marketing and Advertising', 'marketing-and-advertising', 'Signage, pamphlets, and local promotions', 1, 1),
('Bank and Payment Charges', 'bank-and-payment-charges', 'POS terminal fees, UPI/card MDR, bank charges', 1, 1),
('Cleaning and Housekeeping', 'cleaning-and-housekeeping', 'Sanitation, cleaning supplies, and waste disposal', 1, 1),
('Other Expenses', 'other-expenses', 'Miscellaneous operating expenses', 1, 1);
