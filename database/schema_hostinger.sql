-- Import this into the existing Hostinger database (u387533797_dnjt).
-- Do NOT run CREATE DATABASE — Hostinger already created the DB.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS settlement_items;
DROP TABLE IF EXISTS settlements;
DROP TABLE IF EXISTS invoice_items;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS auction_lots;
DROP TABLE IF EXISTS auctions;
DROP TABLE IF EXISTS companies;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL DEFAULT 'Admin',
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(60) NULL,
  email VARCHAR(190) NULL,
  address VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auctions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auction_no INT UNSIGNED NOT NULL UNIQUE,
  file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  total_lots INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auction_lots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auction_id INT UNSIGNED NOT NULL,
  lot_no INT UNSIGNED NOT NULL,
  company_id INT UNSIGNED NULL,
  title VARCHAR(500) NULL,
  final_title VARCHAR(500) NULL,
  description MEDIUMTEXT NULL,
  video_url VARCHAR(600) NULL,
  code VARCHAR(60) NULL,
  retail_value DECIMAL(12,2) NULL,
  appraised_value DECIMAL(12,2) NULL,
  start_bid DECIMAL(12,2) NULL,
  min_est_each DECIMAL(12,2) NULL,
  max_est_each DECIMAL(12,2) NULL,
  price DECIMAL(12,2) NULL,
  price_base DECIMAL(12,2) NULL,
  price_per_carat DECIMAL(12,2) NULL,
  img_url VARCHAR(600) NULL,
  stock_number VARCHAR(80) NULL,
  certificate_number VARCHAR(80) NULL,
  certificate_url VARCHAR(600) NULL,
  vendor_phone VARCHAR(80) NULL,
  UNIQUE KEY uq_auction_lot (auction_id, lot_no),
  KEY idx_lot_company (company_id),
  CONSTRAINT fk_lot_auction FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE CASCADE,
  CONSTRAINT fk_lot_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auction_id INT UNSIGNED NOT NULL,
  bidcard_no VARCHAR(40) NOT NULL,
  client_name VARCHAR(190) NOT NULL,
  client_email VARCHAR(190) NULL,
  client_phone VARCHAR(60) NULL,
  client_address VARCHAR(500) NULL,
  sale_no INT UNSIGNED NULL,
  auction_date DATE NULL,
  hibid_invoice_no VARCHAR(60) NULL,
  settlement_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  balance_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  status ENUM('paid','unpaid') NOT NULL DEFAULT 'unpaid',
  lot_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  buyers_premium_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  charges_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  receipts_total DECIMAL(12,2) NULL,
  surcharge_total DECIMAL(12,2) NULL,
  customer_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
  pdf_name VARCHAR(255) NOT NULL,
  pdf_path VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_invoice (auction_id, bidcard_no),
  KEY idx_inv_status (status),
  CONSTRAINT fk_inv_auction FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  auction_lot_id INT UNSIGNED NULL,
  lot_no INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  invoice_amount DECIMAL(12,2) NOT NULL,
  start_bid DECIMAL(12,2) NULL,
  company_id INT UNSIGNED NULL,
  certificate_number VARCHAR(80) NULL,
  company_price DECIMAL(12,2) NULL,
  price_currency ENUM('USD','INR') NOT NULL DEFAULT 'USD',
  payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid',
  fulfillment_state VARCHAR(40) NOT NULL DEFAULT 'ordered',
  tracking_carrier VARCHAR(10) NULL,
  tracking_number VARCHAR(120) NULL,
  dispatched_at DATETIME NULL,
  paid_at DATETIME NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_item (invoice_id, lot_no),
  KEY idx_item_company (company_id, payment_status),
  KEY idx_item_fulfillment (fulfillment_state),
  KEY idx_item_dispatched (dispatched_at),
  CONSTRAINT fk_item_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_item_lot FOREIGN KEY (auction_lot_id) REFERENCES auction_lots(id) ON DELETE SET NULL,
  CONSTRAINT fk_item_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE gifts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auction_id INT UNSIGNED NOT NULL,
  invoice_id INT UNSIGNED NULL,
  invoice_item_id INT UNSIGNED NULL,
  client_name VARCHAR(190) NOT NULL,
  bidcard_no VARCHAR(40) NULL,
  company_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gift_company (company_id),
  KEY idx_gift_auction (auction_id),
  KEY idx_gift_item (invoice_item_id),
  CONSTRAINT fk_gift_auction FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE RESTRICT,
  CONSTRAINT fk_gift_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
  CONSTRAINT fk_gift_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_shapes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stocks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  shape_id INT UNSIGNED NULL,
  amount DECIMAL(12,2) NOT NULL,
  carat DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  notes TEXT NULL,
  invoice_id INT UNSIGNED NULL,
  invoice_item_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_stock_company (company_id),
  KEY idx_stock_shape (shape_id),
  KEY idx_stock_item (invoice_item_id),
  CONSTRAINT fk_stock_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT,
  CONSTRAINT fk_stock_shape FOREIGN KEY (shape_id) REFERENCES stock_shapes(id) ON DELETE RESTRICT,
  CONSTRAINT fk_stock_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settlements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  invoice_id INT UNSIGNED NULL,
  bill_no VARCHAR(80) NULL,
  total_amount DECIMAL(12,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_set_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT,
  CONSTRAINT fk_set_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settlement_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  settlement_id INT UNSIGNED NOT NULL,
  invoice_item_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  CONSTRAINT fk_si_set FOREIGN KEY (settlement_id) REFERENCES settlements(id) ON DELETE CASCADE,
  CONSTRAINT fk_si_item FOREIGN KEY (invoice_item_id) REFERENCES invoice_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
