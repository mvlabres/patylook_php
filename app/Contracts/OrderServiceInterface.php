<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use DateTimeImmutable;
use Patylook\Dto\CreateOrderInput;
use Patylook\Dto\OrderFormData;
use Patylook\Dto\OrderTotals;
use Patylook\Dto\Page;
use Patylook\Models\Order;
use Patylook\Models\OrderStatus;
use Patylook\Models\User;

interface OrderServiceInterface
{
    public function formData(): OrderFormData;

    public function create(User $actor, CreateOrderInput $input): Order;

    public function get(int $id): Order;

    /**
     * $from and $to are inclusive days of the order's creation.
     *
     * @return Page<Order>
     */
    public function list(int $page, ?OrderStatus $status, string $search, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): Page;

    /** Total, cost and gain of all orders matching the same filters as list(), not only those of one page. */
    public function totals(?OrderStatus $status, string $search, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): OrderTotals;

    public function changeStatus(int $id, OrderStatus $next): void;
}
