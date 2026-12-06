<?php

declare(strict_types=1);

namespace Patylook\Models;

/** How a payment type is paid; classifies the type only (no payment is processed). Stored in payment_type.category. */
enum PaymentCategory: string
{
    case Cash = 'cash';
    case Credit = 'credit';
    case Debit = 'debit';
    /** Card payment (operator); `Credit` is the store's own installment plan paid directly to the seller. */
    case CreditCard = 'credit_card';

    /** Portuguese display name. */
    public function label(): string
    {
        return match ($this) {
            self::Cash => 'À vista',
            self::Credit => 'Crédito',
            self::CreditCard => 'Cartão de crédito',
            self::Debit => 'Débito',
        };
    }
}
