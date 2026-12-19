<?php

declare(strict_types=1);

namespace Patylook\Dto;

use DateTimeImmutable;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\Money;

/** One installment as the customer sees it: nothing but what is shown on the public order page. */
final readonly class PublicInstallment
{
    public function __construct(
        public int $number,
        public int $count,
        public DateTimeImmutable $dueDate,
        public Money $amount,
        public InstallmentStatus $status,
        public ?DateTimeImmutable $payDate,
    ) {
    }
}
