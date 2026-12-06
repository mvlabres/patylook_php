<?php

declare(strict_types=1);

namespace Patylook\Dto;

use DateTimeImmutable;
use Patylook\Models\InstallmentStatus;

/** Restricts installment listings: by order number, by (part of) the customer name and by status. */
final readonly class InstallmentFilter
{
    public function __construct(
        public ListParams $params,
        /** 0 matches no installment (the typed order number was not valid). */
        public ?int $orderId = null,
        public string $customer = '',
        public ?InstallmentStatus $status = null,
        public ?DateTimeImmutable $startDate = null,
        public ?DateTimeImmutable $endDate = null,
    ) {
    }
}
