-- Add payment tracking to order_installment
-- status: 'open' (created), 'paid' (set by the user) or 'overdue' (set only by the daily routine)
-- pay_date: day the customer paid; filled when the user changes the status to 'paid'

ALTER TABLE `order_installment`
  ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'open' AFTER `amount`,
  ADD COLUMN `pay_date` DATE NULL AFTER `status`,
  ADD CONSTRAINT `chk_order_installment_status` CHECK (`status` IN ('open', 'paid', 'overdue')),
  ADD INDEX `idx_order_installment_status` (`status`);
