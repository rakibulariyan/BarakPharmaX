-- Pre-P0 Backup 2026-11-28 20:04:23
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS `batches`;
CREATE TABLE `batches` (
  `id` int NOT NULL AUTO_INCREMENT,
  `medicine_id` int DEFAULT NULL,
  `batch_no` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mfg_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `quantity` int DEFAULT '0',
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `mrp` decimal(10,2) DEFAULT NULL,
  `supplier_id` int DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_medicine_id` (`medicine_id`),
  KEY `idx_expiry_date` (`expiry_date`),
  KEY `idx_quantity` (`quantity`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `batches` (`id`,`medicine_id`,`batch_no`,`mfg_date`,`expiry_date`,`quantity`,`purchase_price`,`mrp`,`supplier_id`,`updated_at`,`created_at`) VALUES ('1','1','BA21222','2026-08-06','2030-06-11','9','100.00','200.00','1','2026-11-28 19:46:57','2026-11-28 19:44:13');
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('1','Tablet','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('2','Capsule','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('3','Syrup','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('4','Suspension','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('5','Injection','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('6','Infusion','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('7','Suppository','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('8','Powder','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('9','Granules','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('10','Cream','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('11','Ointment','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('12','Gel','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('13','Lotion','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('14','Drop','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('15','Inhaler','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('16','Patch','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('17','Spray','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('18','Emulsion','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('19','Solution','dosage');
INSERT INTO `categories` (`id`,`name`,`type`) VALUES ('20','Other','dosage');
DROP TABLE IF EXISTS `customer_purchase_log`;
CREATE TABLE `customer_purchase_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `customer_id` int DEFAULT NULL,
  `sale_id` int DEFAULT NULL,
  `amount` decimal(12,2) DEFAULT NULL,
  `date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_customer_id` (`customer_id`),
  KEY `idx_sale_id` (`sale_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `customers`;
CREATE TABLE `customers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `dob` date DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `active` tinyint(1) DEFAULT '1',
  `verified` tinyint(1) DEFAULT '0',
  `verify_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verify_sent_at` datetime DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`),
  KEY `idx_phone` (`phone`),
  KEY `idx_verified` (`verified`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `discounts`;
CREATE TABLE `discounts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `value` decimal(10,2) DEFAULT NULL,
  `min_amount` decimal(10,2) DEFAULT '0.00',
  `active` tinyint(1) DEFAULT '1',
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `login_attempts`;
CREATE TABLE `login_attempts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `context` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ts` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ip_context` (`ip`,`context`),
  KEY `idx_ts` (`ts`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `login_attempts` (`id`,`ip`,`context`,`ts`) VALUES ('1','::1','supplier','2026-10-25 09:18:39');
INSERT INTO `login_attempts` (`id`,`ip`,`context`,`ts`) VALUES ('2','127.0.0.1','forgot_admin','2026-11-28 19:29:53');
DROP TABLE IF EXISTS `medicines`;
CREATE TABLE `medicines` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `generic_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `company` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `custom_category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hsn_code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gst_percent` decimal(5,2) DEFAULT '12.00',
  `description` text COLLATE utf8mb4_unicode_ci,
  `rack_location` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_name` (`name`),
  KEY `idx_category` (`category`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `medicines` (`id`,`name`,`generic_name`,`company`,`category`,`custom_category`,`hsn_code`,`gst_percent`,`description`,`rack_location`,`updated_at`,`created_at`) VALUES ('1','Test Medicine','','Abott','Capsule',NULL,'','0.00','','','2026-11-28 19:42:04','2026-11-28 19:42:04');
DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `portal` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_token` (`token`),
  KEY `idx_portal_user` (`portal`,`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `password_resets` (`id`,`portal`,`user_id`,`email`,`token`,`expires_at`,`used_at`,`created_at`) VALUES ('1','admin','1','rakibulsc2@gmail.com','03e666399129bdebf3f33ae6af8fcb0ab38e1903bfea4294edfe7585bf9a7971','2026-11-28 20:29:53','2026-11-28 19:30:50','2026-11-28 19:29:53');
DROP TABLE IF EXISTS `patient_messages`;
CREATE TABLE `patient_messages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `customer_id` int NOT NULL,
  `direction` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT 'in',
  `message` text COLLATE utf8mb4_unicode_ci,
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `created_by` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_customer_id` (`customer_id`),
  KEY `idx_is_read` (`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `po_items`;
CREATE TABLE `po_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `po_id` int DEFAULT NULL,
  `medicine_id` int DEFAULT NULL,
  `quantity` int DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `mrp` decimal(10,2) DEFAULT NULL,
  `received_qty` int DEFAULT '0',
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_po_id` (`po_id`),
  KEY `idx_medicine_id_po` (`medicine_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `po_items` (`id`,`po_id`,`medicine_id`,`quantity`,`price`,`mrp`,`received_qty`,`updated_at`) VALUES ('1','1','1','10','100.00','200.00','10','2026-11-28 19:44:13');
DROP TABLE IF EXISTS `purchase_orders`;
CREATE TABLE `purchase_orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `supplier_id` int DEFAULT NULL,
  `po_date` date DEFAULT NULL,
  `status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `total` decimal(12,2) DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `shipped_at` datetime DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_supplier_id` (`supplier_id`),
  KEY `idx_po_date` (`po_date`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `purchase_orders` (`id`,`supplier_id`,`po_date`,`status`,`total`,`notes`,`shipped_at`,`received_at`,`updated_at`,`created_at`) VALUES ('1','1','2026-11-28','received','1000.00','',NULL,'2026-11-28 19:44:13','2026-11-28 19:44:13','2026-11-28 19:43:12');
DROP TABLE IF EXISTS `return_items`;
CREATE TABLE `return_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `return_id` int DEFAULT NULL,
  `sale_item_id` int DEFAULT NULL,
  `quantity` int DEFAULT NULL,
  `price` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_return_id` (`return_id`),
  KEY `idx_sale_item_id` (`sale_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `returns`;
CREATE TABLE `returns` (
  `id` int NOT NULL AUTO_INCREMENT,
  `sale_id` int DEFAULT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `refund_amount` decimal(12,2) DEFAULT NULL,
  `status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `stock_adjusted` tinyint(1) DEFAULT '0',
  `requested_by` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_id` int DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sale_id` (`sale_id`),
  KEY `idx_customer_id` (`customer_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `sales`;
CREATE TABLE `sales` (
  `id` int NOT NULL AUTO_INCREMENT,
  `customer_id` int DEFAULT NULL,
  `sale_date` date DEFAULT NULL,
  `total_amount` decimal(12,2) DEFAULT NULL,
  `gst_amount` decimal(12,2) DEFAULT NULL,
  `discount_amount` decimal(12,2) DEFAULT NULL,
  `discount_id` int DEFAULT NULL,
  `grand_total` decimal(12,2) DEFAULT NULL,
  `payment_method` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `upi_ref` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cheque_no` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cheque_bank` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cheque_date` date DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sale_date` (`sale_date`),
  KEY `idx_customer_id` (`customer_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `sales` (`id`,`customer_id`,`sale_date`,`total_amount`,`gst_amount`,`discount_amount`,`discount_id`,`grand_total`,`payment_method`,`upi_ref`,`cheque_no`,`cheque_bank`,`cheque_date`,`created_by`,`created_at`) VALUES ('1',NULL,'2026-11-28','200.00','0.00','0.00',NULL,'200.00','cash','','','',NULL,'1','2026-11-28 19:46:57');
DROP TABLE IF EXISTS `sales_items`;
CREATE TABLE `sales_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `sale_id` int DEFAULT NULL,
  `medicine_id` int DEFAULT NULL,
  `batch_id` int DEFAULT NULL,
  `quantity` int DEFAULT NULL,
  `mrp` decimal(10,2) DEFAULT NULL,
  `price` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sale_id` (`sale_id`),
  KEY `idx_medicine_id` (`medicine_id`),
  KEY `idx_batch_id` (`batch_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `sales_items` (`id`,`sale_id`,`medicine_id`,`batch_id`,`quantity`,`mrp`,`price`) VALUES ('1','1','1','1','1','200.00','200.00');
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `store_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `store_address` text COLLATE utf8mb4_unicode_ci,
  `store_phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `store_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `store_gst` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `store_dl` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `currency` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT '&#8377;',
  `low_qty` int DEFAULT '10',
  `expiry_days` int DEFAULT '90',
  `smtp_host` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `smtp_port` int DEFAULT '587',
  `smtp_user` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `smtp_pass` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `smtp_from` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `smtp_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `smtp_secure` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT 'tls',
  `setup_done` tinyint(1) DEFAULT '0',
  `storage` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'json',
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `settings` (`id`,`store_name`,`store_address`,`store_phone`,`store_email`,`store_gst`,`store_dl`,`currency`,`low_qty`,`expiry_days`,`smtp_host`,`smtp_port`,`smtp_user`,`smtp_pass`,`smtp_from`,`smtp_name`,`smtp_secure`,`setup_done`,`storage`,`updated_at`,`created_at`) VALUES ('1','Rakibul Store','','','abcd@gmail.com','','','&#8377;','10','90','127.0.0.1','1025','','','abcd@gmail.com','Rakibul Store','none','1','mysql','2026-11-28 19:18:49','2026-10-25 02:08:01');
DROP TABLE IF EXISTS `stock_adjustments`;
CREATE TABLE `stock_adjustments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `batch_id` int DEFAULT NULL,
  `medicine_id` int DEFAULT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quantity` int DEFAULT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `old_qty` int DEFAULT NULL,
  `new_qty` int DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_batch_id` (`batch_id`),
  KEY `idx_medicine_id` (`medicine_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `stock_adjustments` (`id`,`batch_id`,`medicine_id`,`type`,`quantity`,`reason`,`old_qty`,`new_qty`,`user_id`,`created_at`) VALUES ('1','1','1','add','10','PO Received: PO-00001','0','10','1','2026-11-28 19:44:13');
INSERT INTO `stock_adjustments` (`id`,`batch_id`,`medicine_id`,`type`,`quantity`,`reason`,`old_qty`,`new_qty`,`user_id`,`created_at`) VALUES ('2','1','1','remove','1','Sale: DRX-2026-00001','10','9','1','2026-11-28 19:46:57');
DROP TABLE IF EXISTS `supplier_messages`;
CREATE TABLE `supplier_messages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `supplier_id` int DEFAULT NULL,
  `supplier_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sender_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subject` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `message` text COLLATE utf8mb4_unicode_ci,
  `direction` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT 'in',
  `reply` text COLLATE utf8mb4_unicode_ci,
  `replied_at` datetime DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'unread',
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_supplier_id` (`supplier_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `supplier_users`;
CREATE TABLE `supplier_users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `supplier_id` int DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `username` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `active` tinyint(1) DEFAULT '1',
  `verified` tinyint DEFAULT '0',
  `last_login` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_supplier_id` (`supplier_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `suppliers`;
CREATE TABLE `suppliers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `gst_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dl_no` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `suppliers` (`id`,`name`,`contact`,`phone`,`email`,`address`,`gst_no`,`dl_no`,`updated_at`,`created_at`) VALUES ('1','Test Company','Test Person','7888888888','','','','','2026-11-28 19:41:14','2026-11-28 19:41:14');
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `username` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'staff',
  `permissions` text COLLATE utf8mb4_unicode_ci,
  `active` tinyint(1) DEFAULT '1',
  `last_login` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`),
  KEY `idx_role` (`role`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `users` (`id`,`name`,`username`,`email`,`password`,`role`,`permissions`,`active`,`last_login`,`updated_at`,`created_at`) VALUES ('1','Rakibul Islam','rakibul','rakibulsc2@gmail.com','$2y$12$LxPipNnW1J9k52o.eiFMeeoRVvFOTQSimfBCuL9UFfkqFHTEvoTGC','admin',NULL,'1','2026-11-28 19:31:11','2026-11-28 19:30:50','2026-10-25 02:08:01');
SET FOREIGN_KEY_CHECKS=1;
