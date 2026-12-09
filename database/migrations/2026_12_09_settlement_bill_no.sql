-- Run once on Hostinger if bill_no is missing:
-- ALTER TABLE settlements ADD COLUMN bill_no VARCHAR(80) NULL AFTER invoice_id;

ALTER TABLE settlements ADD COLUMN bill_no VARCHAR(80) NULL AFTER invoice_id;
