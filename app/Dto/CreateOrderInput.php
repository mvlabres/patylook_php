<?php

declare(strict_types=1);

namespace Patylook\Dto;

use Patylook\Models\Money;

final readonly class CreateOrderInput
{
    /**
     * @param list<OrderItemInput> $items
     */
    public function __construct(
        public int $customerId,
        public int $paymentTypeId,
        public Money $discount,
        public string $notes,
        public array $items,
        /** Only used when the payment type is credit. */
        public ?int $installments = null,
        /** Day of the month the installments fall due on; only used when the payment type is credit. */
        public ?int $dueDay = null,
        /** Combined payments: the credit payment type that settles what the down payment leaves over. */
        public ?int $secondPaymentTypeId = null,
        /** Combined payments: the down payment, paid with the first payment type. */
        public ?Money $partialPayment = null,
    ) {
    }
}
