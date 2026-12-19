-- Link público do pedido: o cliente vê o resumo do seu pedido sem login, por um token aleatório (128 bits) que não
-- dá para adivinhar. Gerado quando o atendente abre o pedido pela primeira vez.
ALTER TABLE `orders`
  ADD COLUMN `public_token` CHAR(32) NULL,
  ADD UNIQUE KEY `uk_orders_public_token` (`public_token`);
