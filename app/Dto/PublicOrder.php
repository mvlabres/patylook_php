<?php

declare(strict_types=1);

namespace Patylook\Dto;

use DateTimeImmutable;
use Patylook\Models\Money;
use Patylook\Models\OrderStatus;

/**
 * The summary of an order for its customer. Deliberately separate from the Order model: the public page is
 * built from this and nothing else, so no internal data (ids, cost, notes, seller) can reach it.
 */
final readonly class PublicOrder
{
    /**
     * @param list<PublicInstallment> $installments
     * @param list<string> $productNames
     */
    public function __construct(
        public int $number,
        public string $customerName,
        public array $productNames,
        public string $paymentTypeName,
        public OrderStatus $status,
        public ?DateTimeImmutable $createdAt,
        public array $installments,
        public Money $installmentsTotal,
        public Money $subtotal,
        public Money $paymentAddition,
        public Money $discount,
        public Money $total,
        /** The payment type of the down payment of a combined payment (null for a single payment). */
        public ?string $downPaymentTypeName = null,
        public ?Money $downPayment = null,
    ) {
    }
}
