<?php

declare(strict_types=1);

namespace Patylook\Dto;

use Patylook\Models\Money;
use Patylook\Models\OrderInstallment;
use Patylook\Support\Fixed2;

/** A paid installment with what its order cost and sold for, to tell how much of the amount paid is cost and gain. */
final readonly class PaidInstallment
{
    public function __construct(
        public OrderInstallment $installment,
        /** Product, packaging and logistics cost of the whole order, as snapshotted on its items. */
        public Money $orderCost = new Money(0),
        /** The order's final total. */
        public Money $orderTotal = new Money(0),
    ) {
    }

    /**
     * The part of the amount paid that is cost: the order's cost percentage (cost / final total) applied to the
     * amount, rounded to the cent. Installments may have been paid for different amounts, so each is proportional.
     */
    public function cost(): Money
    {
        $total = $this->orderTotal->cents;
        $amount = $this->installment->amount->cents;
        if ($total <= 0 || $amount === 0) {
            return Money::zero();
        }
        $cost = $this->orderCost->cents;
        // Falls back to floating point only when the product would not fit an int (absurdly large amounts).
        if (abs($amount) > intdiv(PHP_INT_MAX, max(1, abs($cost)))) {
            return new Money((int) round($amount * ($cost / $total)));
        }
        return new Money(Fixed2::roundDiv($amount * $cost, $total));
    }

    /** The rest of the amount paid: the order's gain percentage ((final total - cost) / final total) applied to it. */
    public function gain(): Money
    {
        return $this->installment->amount->minus($this->cost());
    }
}
