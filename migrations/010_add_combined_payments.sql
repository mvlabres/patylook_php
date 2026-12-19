ALTER TABLE `orders`
  ADD COLUMN `second_payment_type_id` INT NULL,
  ADD COLUMN `partial_payment` DECIMAL(12, 2) NULL;
