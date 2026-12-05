<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use DateTimeImmutable;
use Patylook\Dto\ListResult;
use Patylook\Dto\OrderFilter;
use Patylook\Dto\OrderSummary;
use Patylook\Dto\OrderTotals;
use Patylook\Models\Order;
use Patylook\Models\OrderStatus;

interface OrderRepositoryInterface
{
    /** Inserts the order, its items and its installment plan, setting $order->id. */
    public function create(Order $order): void;

    /** @throws \Patylook\Exceptions\NotFoundException */
    public function findById(int $id): Order;

    /** @return ListResult<Order> */
    public function list(OrderFilter $filter): ListResult;

    /** Sums total and cost of every order matching the filter's status, search and dates (paging ignored). */
    public function totals(OrderFilter $filter): OrderTotals;

    /**
     * Changes the status only if it is currently $from.
     *
     * @throws \Patylook\Exceptions\ConflictException otherwise
     */
    public function updateStatus(int $id, OrderStatus $from, OrderStatus $to): void;

    /** Aggregates orders created between $since and $until (inclusive). */
    public function summary(DateTimeImmutable $since, DateTimeImmutable $until): OrderSummary;

    /** @return list<Order> */
    public function recent(int $limit, DateTimeImmutable $since, DateTimeImmutable $until): array;
}
