<?php

declare(strict_types=1);

namespace Patylook\Models;

use DateTimeImmutable;

final readonly class OrderInstallment
{
    public function __construct(
        public int $id = 0,
        public int $orderId = 0,
        public int $installmentNumber = 0,
        public DateTimeImmutable $dueDate = new DateTimeImmutable(),
        public Money $amount = new Money(0),
        public ?DateTimeImmutable $createdAt = null,
        public InstallmentStatus $status = InstallmentStatus::Open,
        public ?DateTimeImmutable $payDate = null,
        public int $customerId = 0, // read-only projections
        public string $customerName = '',
        public int $installmentCount = 0,
        public OrderStatus $orderStatus = OrderStatus::Open,
    ) {
    }
}
