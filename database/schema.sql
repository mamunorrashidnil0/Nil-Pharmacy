-- Nil Pharmacy - full database schema
-- Import this file in phpMyAdmin (Import > choose file > Go).
-- WARNING: this drops and recreates all Nil Pharmacy tables (all data in them is lost).
-- Full v7 schema (all earlier upgrade files are already included here). Back up your data first if you have any.

CREATE DATABASE IF NOT EXISTS nil_pharmacy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE nil_pharmacy;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS sms_log, shift_closings, supplier_returns, medicine_requests, supplier_payments, password_otps, login_sessions, activity_log, stock_adjustments, sale_return_items, sale_returns, sale_items, sales,
  customers, purchase_items, purchases, medicine_batches, medicines, categories, suppliers,
  users, settings, admins, employees;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(100) NOT NULL UNIQUE,
  phone VARCHAR(11) NOT NULL,
  nid VARCHAR(10) NULL UNIQUE,
  address VARCHAR(255) NULL,
  photo VARCHAR(255) NULL,
  nid_image VARCHAR(255) NULL,
  role ENUM('admin','pharmacist','cashier') NOT NULL DEFAULT 'cashier',
  permissions TEXT NULL,
  lang ENUM('en','bn') NOT NULL DEFAULT 'en',   -- screen language chosen by the user                    -- NULL = role default access; JSON list = custom access set by admin
  password_hash VARCHAR(255) NULL,          -- NULL = staff has not set a password yet
  password_changed_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  failed_logins INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Every login with its logout time
CREATE TABLE login_sessions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  login_at DATETIME NOT NULL,
  logout_at DATETIME NULL,
  last_activity_at DATETIME NULL,
  logout_reason ENUM('manual','timeout','new_login') NULL,
  ip VARCHAR(45),
  user_agent VARCHAR(255),
  INDEX idx_ls_user (user_id, login_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One-time codes sent by email (first-time password setup and forgot password)
CREATE TABLE password_otps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  purpose ENUM('setup','reset') NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_otp_user (user_id, purpose),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE settings (
  `key` VARCHAR(50) PRIMARY KEY,
  `value` TEXT
) ENGINE=InnoDB;

INSERT INTO settings (`key`, `value`) VALUES
 ('pharmacy_name', 'Nil Pharmacy'),
 ('address', 'Dhaka, Bangladesh'),
 ('phone', ''),
 ('license_no', ''),
 ('currency', 'Tk'),
 ('vat_percent', '0'),
 ('expiry_alert_days', '90'),
 ('invoice_footer', 'Thank you! Sold medicines are not returnable without receipt.'),
 ('session_timeout_minutes', '30'),
 ('smtp_host', 'smtp.gmail.com'),
 ('smtp_port', '587'),
 ('smtp_secure', 'tls'),
 ('smtp_user', ''),
 ('smtp_pass', ''),
 ('smtp_from_name', 'Nil Pharmacy'),
 ('favicon', ''), ('favicon_ver', '1'),
 ('backup_enabled', '0'), ('backup_dir', ''), ('backup_interval_minutes', '30'), ('backup_keep', '30'),
 ('last_backup_at', ''), ('last_backup_sig', ''), ('last_backup_file', ''), ('last_backup_error', ''),
 ('invoice_format', 'a4'), ('rx_photo_required', '0'),
 ('loyalty_enabled', '1'), ('points_per_100', '1'), ('point_value', '1'),
 ('sms_enabled', '0'), ('sms_method', 'GET'), ('sms_api_url', ''), ('sms_post_body', ''), ('sms_on_sale', '1'), ('sms_reminders', '1'),
 ('sms_sale_template', 'Thank you for shopping at {pharmacy}. Invoice {invoice}, total Tk {total}.{points}'),
 ('sms_reminder_template', 'Dear {name}, your medicines from {pharmacy} (invoice {invoice}) may be running out. Please visit us to refill.');

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT INTO categories (name) VALUES
 ('Tablet'),('Capsule'),('Syrup'),('Injection'),('Ointment / Cream'),('Drops'),('Inhaler'),('Surgical'),('Baby care'),('Others');

CREATE TABLE suppliers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  contact_person VARCHAR(100),
  phone VARCHAR(20),
  email VARCHAR(100),
  address VARCHAR(255),
  note VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Medicine master (product). Stock thake batch e.
CREATE TABLE medicines (
  id INT AUTO_INCREMENT PRIMARY KEY,
  barcode VARCHAR(60) NULL UNIQUE,
  brand_name VARCHAR(120) NOT NULL,
  generic_name VARCHAR(150),
  category_id INT NULL,
  dosage_form VARCHAR(50),
  strength VARCHAR(50),
  manufacturer VARCHAR(120),
  unit VARCHAR(20) NOT NULL DEFAULT 'pcs',
  purchase_price DECIMAL(10,2) NOT NULL DEFAULT 0,   -- latest buying price per unit
  selling_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  reorder_level INT NOT NULL DEFAULT 10,
  rack_location VARCHAR(30),
  prescription_required TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_brand (brand_name),
  INDEX idx_generic (generic_name),
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE medicine_batches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  medicine_id INT NOT NULL,
  batch_number VARCHAR(60) NOT NULL,
  expiry_date DATE NOT NULL,
  purchase_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  mrp DECIMAL(10,2) NOT NULL DEFAULT 0,
  quantity INT NOT NULL DEFAULT 0,
  supplier_id INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_med_batch (medicine_id, batch_number),
  INDEX idx_expiry (expiry_date),
  FOREIGN KEY (medicine_id) REFERENCES medicines(id),
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE purchases (
  id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT NOT NULL,
  invoice_no VARCHAR(60),
  purchase_date DATE NOT NULL,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  note VARCHAR(255),
  user_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE purchase_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  purchase_id INT NOT NULL,
  medicine_id INT NOT NULL,
  batch_id INT NOT NULL,
  quantity INT NOT NULL,
  unit_cost DECIMAL(10,2) NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
  FOREIGN KEY (medicine_id) REFERENCES medicines(id),
  FOREIGN KEY (batch_id) REFERENCES medicine_batches(id)
) ENGINE=InnoDB;

CREATE TABLE supplier_payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT NOT NULL,
  purchase_id INT NULL,
  amount DECIMAL(12,2) NOT NULL,
  method ENUM('cash','bank','bkash','nagad','cheque','return') NOT NULL DEFAULT 'cash',
  reference VARCHAR(100) NULL,
  user_id INT NOT NULL,
  paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sp_supplier (supplier_id, paid_at),
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE SET NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) UNIQUE,
  address VARCHAR(255),
  discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,   -- regular customer discount
  points INT NOT NULL DEFAULT 0,                      -- loyalty points balance
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE sales (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(30) NOT NULL UNIQUE,
  customer_id INT NULL,
  subtotal DECIMAL(12,2) NOT NULL,
  discount DECIMAL(12,2) NOT NULL DEFAULT 0,
  vat DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL,
  paid DECIMAL(12,2) NOT NULL DEFAULT 0,
  payment_method ENUM('cash','card','bkash','nagad','banglaqr','due') NOT NULL DEFAULT 'cash',
  transaction_id VARCHAR(60) NULL,
  points_redeemed INT NOT NULL DEFAULT 0,
  points_earned INT NOT NULL DEFAULT 0,
  prescription_ref VARCHAR(100),
  prescription_image VARCHAR(255) NULL,
  reminder_date DATE NULL,             -- refill reminder SMS date
  reminder_sent_at DATETIME NULL,
  status ENUM('completed','returned','partially_returned') NOT NULL DEFAULT 'completed',
  user_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_created (created_at),
  INDEX idx_trx (transaction_id),
  INDEX idx_reminder (reminder_date, reminder_sent_at),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE sale_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sale_id INT NOT NULL,
  medicine_id INT NOT NULL,
  batch_id INT NOT NULL,
  quantity INT NOT NULL,
  returned_qty INT NOT NULL DEFAULT 0,
  unit_price DECIMAL(10,2) NOT NULL,
  unit_cost DECIMAL(10,2) NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
  FOREIGN KEY (medicine_id) REFERENCES medicines(id),
  FOREIGN KEY (batch_id) REFERENCES medicine_batches(id)
) ENGINE=InnoDB;

CREATE TABLE sale_returns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sale_id INT NOT NULL,
  refund_amount DECIMAL(12,2) NOT NULL,
  reason VARCHAR(255),
  user_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (sale_id) REFERENCES sales(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE sale_return_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  return_id INT NOT NULL,
  sale_item_id INT NOT NULL,
  quantity INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (return_id) REFERENCES sale_returns(id) ON DELETE CASCADE,
  FOREIGN KEY (sale_item_id) REFERENCES sale_items(id)
) ENGINE=InnoDB;

-- Damage / expired write-off / manual correction
CREATE TABLE stock_adjustments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  batch_id INT NOT NULL,
  change_qty INT NOT NULL,
  reason ENUM('expired','damaged','lost','correction','returned_to_supplier') NOT NULL,
  note VARCHAR(255),
  user_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (batch_id) REFERENCES medicine_batches(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE activity_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(60) NOT NULL,
  details VARCHAR(500),
  ip VARCHAR(45),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_log_created (created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE medicine_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  medicine_id INT NULL,                         -- set when the medicine is already in the list
  medicine_name VARCHAR(150) NOT NULL,          -- name as typed (for medicines not in the list yet)
  quantity INT NOT NULL DEFAULT 1,
  priority ENUM('normal','urgent') NOT NULL DEFAULT 'normal',
  customer_name VARCHAR(120) NULL,
  customer_phone VARCHAR(11) NULL,
  note VARCHAR(255) NULL,
  status ENUM('pending','ordered','received','rejected','cancelled') NOT NULL DEFAULT 'pending',
  status_note VARCHAR(255) NULL,
  requested_by INT NOT NULL,
  handled_by INT NULL,
  handled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mr_status (status, created_at),
  FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE SET NULL,
  FOREIGN KEY (requested_by) REFERENCES users(id),
  FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE supplier_returns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT NOT NULL,
  batch_id INT NOT NULL,
  quantity INT NOT NULL,
  credit_amount DECIMAL(12,2) NOT NULL DEFAULT 0,   -- value the supplier gives back
  applied_amount DECIMAL(12,2) NOT NULL DEFAULT 0,  -- part used to reduce our due
  note VARCHAR(255),
  user_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sr_supplier (supplier_id, created_at),
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  FOREIGN KEY (batch_id) REFERENCES medicine_batches(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE shift_closings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  period_start DATETIME NOT NULL,
  period_end DATETIME NOT NULL,
  invoices INT NOT NULL DEFAULT 0,
  opening_cash DECIMAL(12,2) NOT NULL DEFAULT 0,
  cash_sales DECIMAL(12,2) NOT NULL DEFAULT 0,
  cash_refunds DECIMAL(12,2) NOT NULL DEFAULT 0,
  expected_cash DECIMAL(12,2) NOT NULL DEFAULT 0,
  counted_cash DECIMAL(12,2) NOT NULL DEFAULT 0,
  difference DECIMAL(12,2) NOT NULL DEFAULT 0,
  bkash DECIMAL(12,2) NOT NULL DEFAULT 0,
  nagad DECIMAL(12,2) NOT NULL DEFAULT 0,
  banglaqr DECIMAL(12,2) NOT NULL DEFAULT 0,
  card DECIMAL(12,2) NOT NULL DEFAULT 0,
  note VARCHAR(255),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_shift_user (user_id, period_end),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE sms_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(20) NOT NULL,
  message VARCHAR(500) NOT NULL,
  kind ENUM('sale','reminder','test') NOT NULL,
  sale_id INT NULL,
  status ENUM('sent','failed') NOT NULL,
  response VARCHAR(255),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sms_created (created_at)
) ENGINE=InnoDB;
