<?php

declare(strict_types=1);

namespace Patylook\Infrastructure\Database;

use Patylook\Exceptions\SchemaException;

/** Read-only sanity check of the existing database. It never changes it. */
final class SchemaVerifier
{
    /** The width bcrypt hashes need (60 characters). */
    private const MIN_PASSWORD_COLUMN = 60;

    public function __construct(private readonly Database $db)
    {
    }

    /** @throws SchemaException saying what is missing */
    public function verify(): void
    {
        $row = $this->db->selectOne(
            'SELECT CHARACTER_MAXIMUM_LENGTH AS width FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user' AND COLUMN_NAME = 'password'",
        );
        if ($row === null) {
            throw new SchemaException('tabela `user` não encontrada no banco configurado (DB_NAME): confira o nome do banco');
        }
        $width = $row['width'];
        if ($width !== null && (int) $width < self::MIN_PASSWORD_COLUMN) {
            throw new SchemaException(sprintf(
                'a coluna user.password tem %d caracteres e não comporta hashes bcrypt (%d); aplique migrations/001_widen_user_password.sql',
                (int) $width,
                self::MIN_PASSWORD_COLUMN,
            ));
        }
        if (!$this->tableExists('product_images')) {
            throw new SchemaException('tabela product_images não encontrada; execute o bloco dela no schema.sql (somente esse bloco)');
        }
        if (!$this->tableExists('brand')) {
            throw new SchemaException('tabela brand não encontrada; execute o bloco dela no schema.sql (somente esse bloco)');
        }
        if (!$this->tableExists('main_seller')) {
            throw new SchemaException('tabela main_seller não encontrada; aplique migrations/003_add_main_seller.sql');
        }
        $n = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'main_seller' AND COLUMN_NAME = 'pix_key'",
        );
        if ($n === 0) {
            throw new SchemaException('a coluna main_seller.pix_key não existe; aplique migrations/012_add_pix_key_to_main_seller.sql');
        }
        $n = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product' AND COLUMN_NAME = 'brand_id'",
        );
        if ($n === 0) {
            throw new SchemaException('a coluna product.brand_id não existe; aplique migrations/002_add_product_brand.sql');
        }
        $n = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product' AND COLUMN_NAME = 'gender'",
        );
        if ($n === 0) {
            throw new SchemaException('a coluna product.gender não existe; aplique migrations/004_add_product_gender.sql');
        }
        $n = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_type' AND COLUMN_NAME = 'category'",
        );
        if ($n === 0) {
            throw new SchemaException('a coluna payment_type.category não existe; aplique migrations/006_add_payment_type_category.sql');
        }
        $n = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'installments'",
        );
        if ($n === 0) {
            throw new SchemaException('a coluna orders.installments não existe; aplique migrations/005_add_order_installment.sql');
        }
        $n = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'public_token'",
        );
        if ($n === 0) {
            throw new SchemaException('a coluna orders.public_token não existe; aplique migrations/011_add_order_public_token.sql');
        }
        if (!$this->tableExists('order_installment')) {
            throw new SchemaException('tabela order_installment não encontrada; aplique migrations/008_create_order_installment_table.sql');
        }
        $n = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_installment' AND COLUMN_NAME = 'status'",
        );
        if ($n === 0) {
            throw new SchemaException('a coluna order_installment.status não existe; aplique migrations/009_add_status_and_pay_date_to_order_installment.sql');
        }
    }

    private function tableExists(string $table): bool
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table],
        ) > 0;
    }
}
