-- VL Store: additive change to the EXISTING database.
--
-- Chave PIX do vendedor principal: aparece (chave + QR Code gerado na hora) na imagem do pedido enviada
-- pelo WhatsApp. Aceita CPF/CNPJ (só dígitos), telefone (+5545999999999), e-mail ou chave aleatória.
-- Depois de aplicar, cadastre a chave, por exemplo:
--
--     UPDATE `main_seller` SET `pix_key` = 'sua-chave-pix' ORDER BY `id` LIMIT 1;

ALTER TABLE `main_seller`
  ADD COLUMN `pix_key` VARCHAR(77) NULL AFTER `whatsapp`;
