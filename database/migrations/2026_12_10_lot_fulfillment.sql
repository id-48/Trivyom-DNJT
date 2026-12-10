-- Lot fulfillment / delivery tracking columns
ALTER TABLE invoice_items
  ADD COLUMN fulfillment_state VARCHAR(40) NOT NULL DEFAULT 'ordered' AFTER payment_status,
  ADD COLUMN tracking_carrier VARCHAR(10) NULL AFTER fulfillment_state,
  ADD COLUMN tracking_number VARCHAR(120) NULL AFTER tracking_carrier,
  ADD COLUMN dispatched_at DATETIME NULL AFTER tracking_number;

ALTER TABLE invoice_items
  ADD KEY idx_item_fulfillment (fulfillment_state),
  ADD KEY idx_item_dispatched (dispatched_at);
