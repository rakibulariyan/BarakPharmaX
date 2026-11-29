-- Rollback for Migration 002: Expenditure Module
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `expense_approval_logs`;
DROP TABLE IF EXISTS `expense_attachments`;
DROP TABLE IF EXISTS `expense_ledger_entries`;
DROP TABLE IF EXISTS `expense_payments`;
DROP TABLE IF EXISTS `recurring_expenses`;
DROP TABLE IF EXISTS `expenses`;
DROP TABLE IF EXISTS `expense_categories`;
SET FOREIGN_KEY_CHECKS = 1;
