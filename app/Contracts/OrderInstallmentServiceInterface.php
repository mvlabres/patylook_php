<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use DateTimeImmutable;
use Patylook\Dto\Page;
use Patylook\Dto\PaidInstallmentReport;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\Money;
use Patylook\Models\OrderInstallment;

interface OrderInstallmentServiceInterface
{
    /** @return Page<OrderInstallment> */
    public function list(int $page, ?int $orderId, string $customer, ?InstallmentStatus $status, ?DateTimeImmutable $startDate = null, ?DateTimeImmutable $endDate = null): Page;

    /**
     * The paid installments whose payment date is in the period (a null limit leaves that side open), one page of
     * them with the amount, cost and gain summed over all those of the period. The cost and the gain of an installment
     * are the order's cost and gain percentages of its final total, applied to the amount paid (which may differ
     * among the installments of an order).
     */
    public function listPaid(int $page, ?DateTimeImmutable $from, ?DateTimeImmutable $to): PaidInstallmentReport;

    /** @throws \Patylook\Exceptions\NotFoundException */
    public function get(int $id): OrderInstallment;

    /**
     * Every installment of the order, paid or not, in order.
     *
     * @return list<OrderInstallment>
     */
    public function plan(int $orderId): array;

    /**
     * Applies the status and, optionally, the amount picked by the user. An installment is only handled once the
     * previous ones are paid. Paying needs the payment date (not in the future); reopening clears it, and an
     * installment reopened after its due date goes straight to overdue. A new amount makes the balance owed be
     * split evenly again among the unpaid installments that follow.
     *
     * @throws \Patylook\Exceptions\ValidationException
     * @throws \Patylook\Exceptions\NotFoundException
     */
    public function changeStatus(int $id, InstallmentStatus $status, ?DateTimeImmutable $payDate, ?Money $amount = null): void;

    /** The daily routine: flags the installments past due as overdue and returns how many were flagged. */
    public function markOverdue(): int;
}
