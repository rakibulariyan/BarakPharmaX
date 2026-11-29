-- Rollback for Migration 004: Modular Settings & Backup Logs
DROP TABLE IF EXISTS `backup_logs`;
DROP TABLE IF EXISTS `app_settings`;
