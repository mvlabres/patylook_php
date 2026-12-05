-- Add 'credit_card' category to payment_type
-- This category differentiates credit card payments from installment plans (credit)
-- when payment is made directly to the seller

ALTER TABLE `payment_type`
  DROP CONSTRAINT `chk_payment_category`,
  ADD CONSTRAINT `chk_payment_category` CHECK (`category` IN ('cash', 'credit', 'debit', 'credit_card'));
