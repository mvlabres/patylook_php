<?php

declare(strict_types=1);

namespace Patylook\Dto;

use DateTimeImmutable;
use Patylook\Models\OrderStatus;

/**
 * Restricts order listings. The search matches the customer name or the order id; $from and $to
 * are calendar days (inclusive) compared with the day the order was created.
 */
final readonly class OrderFilter
{
    public function __construct(
        public ListParams $params,
        public ?OrderStatus $status = null,
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $to = null,
    ) {
    }
}
