<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use DateTimeImmutable;
use Patylook\Dto\InstallmentFilter;
use Patylook\Dto\ListParams;
use Patylook\Dto\ListResult;
use Patylook\Dto\PaidInstallment;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\Money;
use Patylook\Models\OrderInstallment;

interface OrderInstallmentRepositoryInterface
{
    /**
     * Installments ordered by due date, nearest first.
     *
     * @return ListResult<OrderInstallment>
     */
    public function list(InstallmentFilter $filter): ListResult;

    /**
     * Paid installments whose payment date falls in the period (a null limit leaves that side open), latest
     * payment first, each with the cost and total of its order.
     *
     * @return ListResult<PaidInstallment>
     */
    public function listPaid(ListParams $params, ?DateTimeImmutable $from, ?DateTimeImmutable $to): ListResult;

    /**
     * Every paid installment of the period, without paging (to sum them).
     *
     * @return list<PaidInstallment>
     */
    public function allPaid(?DateTimeImmutable $from, ?DateTimeImmutable $to): array;

    /** @throws \Patylook\Exceptions\NotFoundException */
    public function findById(int $id): OrderInstallment;

    /**
     * Every installment of an order, paid or not, by installment number.
     *
     * @return list<OrderInstallment>
     */
    public function findByOrder(int $orderId): array;

    /** Sets the status and the payment date (null clears it). */
    public function updateStatus(int $id, InstallmentStatus $status, ?DateTimeImmutable $payDate): void;

    public function updateAmount(int $id, Money $amount): void;

    /**
     * Marks as overdue the open installments of orders not canceled, without a payment date and due before
     * $today, and returns how many there were.
     */
    public function markOverdue(DateTimeImmutable $today): int;
}
