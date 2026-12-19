<?php

declare(strict_types=1);

namespace Patylook\Dto;

use Patylook\Models\Money;

/** One page of paid installments plus the sums over every installment matching the filter. */
final readonly class PaidInstallmentReport
{
    /** @param Page<PaidInstallment> $page */
    public function __construct(
        public Page $page,
        public Money $amount = new Money(0),
        public Money $cost = new Money(0),
        public Money $gain = new Money(0),
    ) {
    }
}
