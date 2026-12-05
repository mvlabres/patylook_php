<?php

declare(strict_types=1);

namespace Patylook\Models;

/** Where an order installment stands. Stored in order_installment.status. */
enum InstallmentStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    /** Set only by the daily routine (or when an installment already past due is reopened); never chosen by the user. */
    case Overdue = 'overdue';

    /** Portuguese display name. */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberto',
            self::Paid => 'Pago',
            self::Overdue => 'Atrasado',
        };
    }

    /**
     * The statuses a user may pick when editing an installment.
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        return [self::Open, self::Paid];
    }
}
