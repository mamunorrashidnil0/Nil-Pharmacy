-- Nil Pharmacy backup
-- Created: 2026-12-06 23:23:35
-- Restore: phpMyAdmin > Import > choose this file > Go

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
CREATE DATABASE IF NOT EXISTS `nil_pharmacy` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `nil_pharmacy`;

DROP TABLE IF EXISTS `activity_log`;
CREATE TABLE `activity_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `details` varchar(500) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_log_created` (`created_at`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `activity_log_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `activity_log` VALUES
('1','1','login','Logged in','::1','2026-12-06 23:15:08'),
('2','1','settings','Updated sale settings','::1','2026-12-06 23:19:36'),
('3','1','sale','Sale INV-261206-00001 total 1320','::1','2026-12-06 23:21:10'),
('4','1','settings','Updated settings','::1','2026-12-06 23:21:44'),
('5','1','sale','Sale INV-261206-00002 total 10.4','::1','2026-12-06 23:23:01');

DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `categories` VALUES
('9','Baby care'),
('2','Capsule'),
('6','Drops'),
('7','Inhaler'),
('4','Injection'),
('5','Ointment / Cream'),
('10','Others'),
('8','Surgical'),
('3','Syrup'),
('1','Tablet');

DROP TABLE IF EXISTS `customers`;
CREATE TABLE `customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `discount_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `points` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `phone` (`phone`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `customers` VALUES
('1','Rahim Uddin','01712345601','Dhanmondi, Dhaka','0.00','0','2026-12-06 23:13:35'),
('2','Karima Begum','01812345602','Mohammadpur, Dhaka','0.00','0','2026-12-06 23:13:35'),
('3','Jamal Hossain','01912345603','Mirpur 10, Dhaka','0.00','0','2026-12-06 23:13:35'),
('4','Shirin Akter','01612345604','Uttara, Dhaka','0.00','0','2026-12-06 23:13:35'),
('5','Abdul Karim','01512345605','Gulshan 1, Dhaka','0.00','0','2026-12-06 23:13:35'),
('6','Sunny Leon','01315108512',NULL,'0.00','13','2026-12-06 23:21:10');

DROP TABLE IF EXISTS `login_sessions`;
CREATE TABLE `login_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `login_at` datetime NOT NULL,
  `logout_at` datetime DEFAULT NULL,
  `last_activity_at` datetime DEFAULT NULL,
  `logout_reason` enum('manual','timeout','new_login') DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ls_user` (`user_id`,`login_at`),
  CONSTRAINT `login_sessions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `login_sessions` VALUES
('1','1','2026-12-06 23:15:08',NULL,'2026-12-06 23:23:35',NULL,'::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36');

DROP TABLE IF EXISTS `medicine_batches`;
CREATE TABLE `medicine_batches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `medicine_id` int(11) NOT NULL,
  `batch_number` varchar(60) NOT NULL,
  `expiry_date` date NOT NULL,
  `purchase_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `mrp` decimal(10,2) NOT NULL DEFAULT 0.00,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `supplier_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_med_batch` (`medicine_id`,`batch_number`),
  KEY `idx_expiry` (`expiry_date`),
  KEY `supplier_id` (`supplier_id`),
  CONSTRAINT `medicine_batches_ibfk_1` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`),
  CONSTRAINT `medicine_batches_ibfk_2` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=32 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `medicine_batches` VALUES
('1','1','NP2312','2027-02-06','0.90','1.20','0','2','2026-12-06 23:13:35'),
('2','1','NP2401','2028-06-06','0.90','1.20','700','2','2026-12-06 23:13:35'),
('3','2','NE2402','2028-08-06','1.90','2.50','600','2','2026-12-06 23:13:35'),
('4','3','AC2403','2028-12-06','0.90','1.20','788','1','2026-12-06 23:13:35'),
('5','4','SC2401','2028-03-06','4.50','6.00','400','1','2026-12-06 23:13:35'),
('6','5','MX2402','2028-10-06','5.20','7.00','60','4','2026-12-06 23:13:35'),
('7','6','SG2311','2027-01-06','5.20','7.00','40','6','2026-12-06 23:13:35'),
('8','7','LS2405','2029-06-06','4.50','6.00','200','7','2026-12-06 23:13:35'),
('9','8','FX2401','2028-04-06','6.80','9.00','150','1','2026-12-06 23:13:35'),
('10','9','AL2402','2028-06-06','2.30','3.00','300','1','2026-12-06 23:13:35'),
('11','10','MN2404','2028-02-06','12.00','16.00','30','5','2026-12-06 23:13:35'),
('12','10','MN2310','2026-11-06','12.00','16.00','20','5','2026-12-06 23:13:35'),
('13','11','AZ2403','2027-12-06','30.00','40.00','20','2','2026-12-06 23:13:35'),
('14','12','ZM2402','2027-10-06','30.00','40.00','60','1','2026-12-06 23:13:35'),
('15','13','CP2401','2027-03-06','11.00','15.00','80','1','2026-12-06 23:13:35'),
('16','14','AM2404','2029-02-06','5.50','7.50','240','2','2026-12-06 23:13:35'),
('17','15','NS2402','2027-12-06','26.00','35.00','25','2','2026-12-06 23:13:35'),
('18','16','TS2312','2027-02-06','60.00','80.00','12','2','2026-12-06 23:13:35'),
('19','17','OR2403','2028-12-06','4.50','6.00','500','1','2026-12-06 23:13:35'),
('20','18','BT2401','2028-06-06','90.00','120.00','8','1','2026-12-06 23:13:35'),
('21','19','IN2405','2027-06-06','420.00','520.00','6','1','2026-12-06 23:13:35'),
('22','20','SM2401','2029-12-06','2.00','5.00','1000','1','2026-12-06 23:13:35');

DROP TABLE IF EXISTS `medicine_requests`;
CREATE TABLE `medicine_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `medicine_id` int(11) DEFAULT NULL,
  `medicine_name` varchar(150) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `priority` enum('normal','urgent') NOT NULL DEFAULT 'normal',
  `customer_name` varchar(120) DEFAULT NULL,
  `customer_phone` varchar(11) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `status` enum('pending','ordered','received','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `status_note` varchar(255) DEFAULT NULL,
  `requested_by` int(11) NOT NULL,
  `handled_by` int(11) DEFAULT NULL,
  `handled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mr_status` (`status`,`created_at`),
  KEY `medicine_id` (`medicine_id`),
  KEY `requested_by` (`requested_by`),
  KEY `handled_by` (`handled_by`),
  CONSTRAINT `medicine_requests_ibfk_1` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`) ON DELETE SET NULL,
  CONSTRAINT `medicine_requests_ibfk_2` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  CONSTRAINT `medicine_requests_ibfk_3` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `medicines`;
CREATE TABLE `medicines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `barcode` varchar(60) DEFAULT NULL,
  `brand_name` varchar(120) NOT NULL,
  `generic_name` varchar(150) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `dosage_form` varchar(50) DEFAULT NULL,
  `strength` varchar(50) DEFAULT NULL,
  `manufacturer` varchar(120) DEFAULT NULL,
  `unit` varchar(20) NOT NULL DEFAULT 'pcs',
  `purchase_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `selling_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reorder_level` int(11) NOT NULL DEFAULT 10,
  `rack_location` varchar(30) DEFAULT NULL,
  `prescription_required` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `barcode` (`barcode`),
  KEY `idx_brand` (`brand_name`),
  KEY `idx_generic` (`generic_name`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `medicines_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `medicines` VALUES
('1','SMP0001','Napa','Paracetamol','1','Tablet','500 mg','Beximco','pcs','0.90','1.20','200','A-1','0','1','2026-12-06 23:13:35'),
('2','SMP0002','Napa Extra','Paracetamol + Caffeine','1','Tablet','500+65 mg','Beximco','pcs','1.90','2.50','150','A-1','0','1','2026-12-06 23:13:35'),
('3','SMP0003','Ace','Paracetamol','1','Tablet','500 mg','Square','pcs','0.90','1.20','200','A-2','0','1','2026-12-06 23:13:35'),
('4','SMP0004','Seclo','Omeprazole','2','Capsule','20 mg','Square','pcs','4.50','6.00','100','B-1','1','1','2026-12-06 23:13:35'),
('5','SMP0005','Maxpro','Esomeprazole','1','Tablet','20 mg','Renata','pcs','5.20','7.00','100','B-1','1','1','2026-12-06 23:13:35'),
('6','SMP0006','Sergel','Esomeprazole','2','Capsule','20 mg','Healthcare','pcs','5.20','7.00','80','B-2','1','1','2026-12-06 23:13:35'),
('7','SMP0007','Losectil','Omeprazole','2','Capsule','20 mg','Eskayef','pcs','4.50','6.00','80','B-2','1','1','2026-12-06 23:13:35'),
('8','SMP0008','Fexo','Fexofenadine','1','Tablet','120 mg','Square','pcs','6.80','9.00','60','C-1','0','1','2026-12-06 23:13:35'),
('9','SMP0009','Alatrol','Cetirizine','1','Tablet','10 mg','Square','pcs','2.30','3.00','100','C-1','0','1','2026-12-06 23:13:35'),
('10','SMP0010','Monas','Montelukast','1','Tablet','10 mg','ACME','pcs','12.00','16.00','50','C-2','1','1','2026-12-06 23:13:35'),
('11','SMP0011','Azithrocin','Azithromycin','1','Tablet','500 mg','Beximco','pcs','30.00','40.00','30','D-1','1','1','2026-12-06 23:13:35'),
('12','SMP0012','Zimax','Azithromycin','1','Tablet','500 mg','Square','pcs','30.00','40.00','30','D-1','1','1','2026-12-06 23:13:35'),
('13','SMP0013','Ciprocin','Ciprofloxacin','1','Tablet','500 mg','Square','pcs','11.00','15.00','40','D-2','1','1','2026-12-06 23:13:35'),
('14','SMP0014','Amdocal','Amlodipine','1','Tablet','5 mg','Beximco','pcs','5.50','7.50','60','E-1','1','1','2026-12-06 23:13:35'),
('15','SMP0015','Napa Syrup','Paracetamol','3','Syrup','120 mg/5 ml','Beximco','bottle','26.00','35.00','20','F-1','0','1','2026-12-06 23:13:35'),
('16','SMP0016','Tusca','Dextromethorphan + others','3','Syrup','100 ml','Beximco','bottle','60.00','80.00','15','F-1','0','1','2026-12-06 23:13:35'),
('17','SMP0017','Orsaline-N','Oral rehydration salts','10','Powder','1 sachet','SMC','pcs','4.50','6.00','100','F-2','0','1','2026-12-06 23:13:35'),
('18','SMP0018','Betnovate','Betamethasone','5','Cream','20 g','GSK','tube','90.00','120.00','10','G-1','1','1','2026-12-06 23:13:35'),
('19','SMP0019','Insulin Mixtard 30','Human insulin','4','Injection','100 IU/ml','Novo Nordisk','vial','420.00','520.00','5','Fridge','1','1','2026-12-06 23:13:35'),
('20','SMP0020','Surgical Mask','Face mask 3-ply','8',NULL,NULL,'Local','pcs','2.00','5.00','100','H-1','0','1','2026-12-06 23:13:35');

DROP TABLE IF EXISTS `password_otps`;
CREATE TABLE `password_otps` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `purpose` enum('setup','reset') NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_otp_user` (`user_id`,`purpose`),
  CONSTRAINT `password_otps_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `purchase_items`;
CREATE TABLE `purchase_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `purchase_id` int(11) NOT NULL,
  `medicine_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_cost` decimal(10,2) NOT NULL,
  `line_total` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `purchase_id` (`purchase_id`),
  KEY `medicine_id` (`medicine_id`),
  KEY `batch_id` (`batch_id`),
  CONSTRAINT `purchase_items_ibfk_1` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `purchase_items_ibfk_2` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`),
  CONSTRAINT `purchase_items_ibfk_3` FOREIGN KEY (`batch_id`) REFERENCES `medicine_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `purchases`;
CREATE TABLE `purchases` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_id` int(11) NOT NULL,
  `invoice_no` varchar(60) DEFAULT NULL,
  `purchase_date` date NOT NULL,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `note` varchar(255) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `supplier_id` (`supplier_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `purchases_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  CONSTRAINT `purchases_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `sale_items`;
CREATE TABLE `sale_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sale_id` int(11) NOT NULL,
  `medicine_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `returned_qty` int(11) NOT NULL DEFAULT 0,
  `unit_price` decimal(10,2) NOT NULL,
  `unit_cost` decimal(10,2) NOT NULL,
  `line_total` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sale_id` (`sale_id`),
  KEY `medicine_id` (`medicine_id`),
  KEY `batch_id` (`batch_id`),
  CONSTRAINT `sale_items_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sale_items_ibfk_2` FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`),
  CONSTRAINT `sale_items_ibfk_3` FOREIGN KEY (`batch_id`) REFERENCES `medicine_batches` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `sale_items` VALUES
('1','1','1','1','300','0','1.20','0.90','360.00'),
('2','1','1','2','800','0','1.20','0.90','960.00'),
('3','2','3','4','12','0','1.20','0.90','14.40');

DROP TABLE IF EXISTS `sale_return_items`;
CREATE TABLE `sale_return_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `return_id` int(11) NOT NULL,
  `sale_item_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `return_id` (`return_id`),
  KEY `sale_item_id` (`sale_item_id`),
  CONSTRAINT `sale_return_items_ibfk_1` FOREIGN KEY (`return_id`) REFERENCES `sale_returns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sale_return_items_ibfk_2` FOREIGN KEY (`sale_item_id`) REFERENCES `sale_items` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `sale_returns`;
CREATE TABLE `sale_returns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sale_id` int(11) NOT NULL,
  `refund_amount` decimal(12,2) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `sale_id` (`sale_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `sale_returns_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`),
  CONSTRAINT `sale_returns_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `sales`;
CREATE TABLE `sales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_no` varchar(30) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `discount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `vat` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL,
  `paid` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` enum('cash','card','bkash','nagad','banglaqr','due') NOT NULL DEFAULT 'cash',
  `transaction_id` varchar(60) DEFAULT NULL,
  `points_redeemed` int(11) NOT NULL DEFAULT 0,
  `points_earned` int(11) NOT NULL DEFAULT 0,
  `prescription_ref` varchar(100) DEFAULT NULL,
  `prescription_image` varchar(255) DEFAULT NULL,
  `reminder_date` date DEFAULT NULL,
  `reminder_sent_at` datetime DEFAULT NULL,
  `status` enum('completed','returned','partially_returned') NOT NULL DEFAULT 'completed',
  `user_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoice_no` (`invoice_no`),
  KEY `idx_created` (`created_at`),
  KEY `idx_trx` (`transaction_id`),
  KEY `idx_reminder` (`reminder_date`,`reminder_sent_at`),
  KEY `customer_id` (`customer_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `sales_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `sales_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `sales` VALUES
('1','INV-261206-00001','6','1320.00','0.00','0.00','1320.00','1320.00','cash',NULL,'0','13','Khalid Shohel',NULL,NULL,NULL,'completed','1','2026-12-06 23:21:10'),
('2','INV-261206-00002','6','14.40','4.00','0.00','10.40','10.40','cash',NULL,'0','0',NULL,NULL,NULL,NULL,'completed','1','2026-12-06 23:23:01');

DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `key` varchar(50) NOT NULL,
  `value` text DEFAULT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `settings` VALUES
('address','Dhaka, Bangladesh'),
('backup_dir',''),
('backup_enabled','0'),
('backup_interval_minutes','30'),
('backup_keep','30'),
('currency','Tk'),
('expiry_alert_days','90'),
('favicon','uploads/public/favicon_6fe82f98313f9e92.png'),
('favicon_ver','1796577305'),
('invoice_footer','Thank you! Sold medicines are not returnable without receipt.'),
('invoice_format','thermal'),
('last_backup_at',''),
('last_backup_error',''),
('last_backup_file',''),
('last_backup_sig',''),
('license_no',''),
('loyalty_enabled','1'),
('pharmacy_name','Nil Pharmacy'),
('phone',''),
('point_value','1'),
('points_per_100','1'),
('rx_photo_required','1'),
('session_timeout_minutes','30'),
('sms_api_url',''),
('sms_enabled','0'),
('sms_method','GET'),
('sms_on_sale','1'),
('sms_post_body',''),
('sms_reminder_template','Dear {name}, your medicines from {pharmacy} (invoice {invoice}) may be running out. Please visit us to refill.'),
('sms_reminders','1'),
('sms_sale_template','Thank you for shopping at {pharmacy}. Invoice {invoice}, total Tk {total}.{points}'),
('smtp_from_name','Nil Pharmacy'),
('smtp_host','smtp.gmail.com'),
('smtp_pass','wxpnsehswilaumwm'),
('smtp_port','587'),
('smtp_secure','tls'),
('smtp_user','mamunorrashidnil@gmail.com'),
('vat_percent','0');

DROP TABLE IF EXISTS `shift_closings`;
CREATE TABLE `shift_closings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `period_start` datetime NOT NULL,
  `period_end` datetime NOT NULL,
  `invoices` int(11) NOT NULL DEFAULT 0,
  `opening_cash` decimal(12,2) NOT NULL DEFAULT 0.00,
  `cash_sales` decimal(12,2) NOT NULL DEFAULT 0.00,
  `cash_refunds` decimal(12,2) NOT NULL DEFAULT 0.00,
  `expected_cash` decimal(12,2) NOT NULL DEFAULT 0.00,
  `counted_cash` decimal(12,2) NOT NULL DEFAULT 0.00,
  `difference` decimal(12,2) NOT NULL DEFAULT 0.00,
  `bkash` decimal(12,2) NOT NULL DEFAULT 0.00,
  `nagad` decimal(12,2) NOT NULL DEFAULT 0.00,
  `banglaqr` decimal(12,2) NOT NULL DEFAULT 0.00,
  `card` decimal(12,2) NOT NULL DEFAULT 0.00,
  `note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_shift_user` (`user_id`,`period_end`),
  CONSTRAINT `shift_closings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `sms_log`;
CREATE TABLE `sms_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `phone` varchar(20) NOT NULL,
  `message` varchar(500) NOT NULL,
  `kind` enum('sale','reminder','test') NOT NULL,
  `sale_id` int(11) DEFAULT NULL,
  `status` enum('sent','failed') NOT NULL,
  `response` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sms_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `stock_adjustments`;
CREATE TABLE `stock_adjustments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `batch_id` int(11) NOT NULL,
  `change_qty` int(11) NOT NULL,
  `reason` enum('expired','damaged','lost','correction','returned_to_supplier') NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `batch_id` (`batch_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `stock_adjustments_ibfk_1` FOREIGN KEY (`batch_id`) REFERENCES `medicine_batches` (`id`),
  CONSTRAINT `stock_adjustments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `supplier_payments`;
CREATE TABLE `supplier_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_id` int(11) NOT NULL,
  `purchase_id` int(11) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `method` enum('cash','bank','bkash','nagad','cheque','return') NOT NULL DEFAULT 'cash',
  `reference` varchar(100) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `paid_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sp_supplier` (`supplier_id`,`paid_at`),
  KEY `purchase_id` (`purchase_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `supplier_payments_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  CONSTRAINT `supplier_payments_ibfk_2` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE SET NULL,
  CONSTRAINT `supplier_payments_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `supplier_returns`;
CREATE TABLE `supplier_returns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `credit_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `applied_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `note` varchar(255) DEFAULT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sr_supplier` (`supplier_id`,`created_at`),
  KEY `batch_id` (`batch_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `supplier_returns_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  CONSTRAINT `supplier_returns_ibfk_2` FOREIGN KEY (`batch_id`) REFERENCES `medicine_batches` (`id`),
  CONSTRAINT `supplier_returns_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


DROP TABLE IF EXISTS `suppliers`;
CREATE TABLE `suppliers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `contact_person` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `suppliers` VALUES
('1','Square Pharmaceuticals Ltd.','Rakib Hasan','01711000001','orders@square.example','Tejgaon, Dhaka','MPO visits every Sunday','1','2026-12-06 23:13:35'),
('2','Beximco Pharmaceuticals Ltd.','Sumon Ahmed','01811000002','sales@beximco.example','Tongi, Gazipur','7-day credit','1','2026-12-06 23:13:35'),
('3','Incepta Pharmaceuticals Ltd.','Tanvir Islam','01911000003',NULL,'Savar, Dhaka',NULL,'1','2026-12-06 23:13:35'),
('4','Renata Limited','Mahfuz Rahman','01611000004',NULL,'Mirpur, Dhaka',NULL,'1','2026-12-06 23:13:35'),
('5','ACME Laboratories Ltd.','Arif Hossain','01511000005',NULL,'Dhamrai, Dhaka','Delivery on Tuesday','1','2026-12-06 23:13:35'),
('6','Healthcare Pharmaceuticals Ltd.','Nayeem Khan','01311000006',NULL,'Gazipur',NULL,'1','2026-12-06 23:13:35'),
('7','Eskayef Pharmaceuticals Ltd.','Shahin Alam','01411000007',NULL,'Tongi, Gazipur',NULL,'1','2026-12-06 23:13:35');

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(11) NOT NULL,
  `nid` varchar(10) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `nid_image` varchar(255) DEFAULT NULL,
  `role` enum('admin','pharmacist','cashier') NOT NULL DEFAULT 'cashier',
  `permissions` text DEFAULT NULL,
  `lang` enum('en','bn') NOT NULL DEFAULT 'en',
  `password_hash` varchar(255) DEFAULT NULL,
  `password_changed_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `failed_logins` int(11) NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `nid` (`nid`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` VALUES
('1','Mamun Or Rashid','mamunorrashidnil','mamunorrashidnil@gmail.com','01737940412',NULL,NULL,NULL,NULL,'admin',NULL,'en','$2y$10$vek4vvy1E.ORartDGEL3uefmk0c5PQ4EBm.pvir53BRmj.X2fJKm.','2026-12-06 23:15:05','1','2026-12-06 23:15:08','0',NULL,NULL,'2026-12-06 23:15:05');

SET FOREIGN_KEY_CHECKS = 1;
-- End of backup
