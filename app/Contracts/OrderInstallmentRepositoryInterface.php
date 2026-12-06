<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use DateTimeImmutable;
use Patylook\Dto\InstallmentFilter;
use Patylook\Dto\ListResult;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\OrderInstallment;

interface OrderInstallmentRepositoryInterface
{
    /**
     * Installments ordered by due date, nearest first.
     *
     * @return ListResult<OrderInstallment>
     */
    public function list(InstallmentFilter $filter): ListResult;

    /** @throws \Patylook\Exceptions\NotFoundException */
    public function findById(int $id): OrderInstallment;

    /** Sets the status and the payment date (null clears it). */
    public function updateStatus(int $id, InstallmentStatus $status, ?DateTimeImmutable $payDate): void;

    /**
     * Marks as overdue the open installments of orders not canceled, without a payment date and due before
     * $today, and returns how many there were.
     */
    public function markOverdue(DateTimeImmutable $today): int;
}
