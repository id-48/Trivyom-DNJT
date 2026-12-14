CREATE TABLE IF NOT EXISTS gifts (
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
