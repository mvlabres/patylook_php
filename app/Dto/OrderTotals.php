<?php

declare(strict_types=1);

namespace Patylook\Dto;

use Patylook\Models\Money;

/** Sum of the total, product cost and real gain of every order matching a listing filter. */
final readonly class OrderTotals
{
    public function __construct(
        public Money $total = new Money(0),
        public Money $cost = new Money(0),
    ) {
    }

    public function profit(): Money
    {
        return $this->total->minus($this->cost);
    }
}
