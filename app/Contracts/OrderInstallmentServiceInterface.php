<?php

declare(strict_types=1);

namespace Patylook\Contracts;

use DateTimeImmutable;
use Patylook\Dto\Page;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\OrderInstallment;

interface OrderInstallmentServiceInterface
{
    /** @return Page<OrderInstallment> */
    public function list(int $page, ?int $orderId, string $customer, ?InstallmentStatus $status, ?DateTimeImmutable $startDate = null, ?DateTimeImmutable $endDate = null): Page;

    /** @throws \Patylook\Exceptions\NotFoundException */
    public function get(int $id): OrderInstallment;

    /**
     * Applies the status picked by the user. Paying needs the payment date (not in the future); reopening
     * clears it, and an installment reopened after its due date goes straight to overdue.
     *
     * @throws \Patylook\Exceptions\ValidationException
     * @throws \Patylook\Exceptions\NotFoundException
     */
    public function changeStatus(int $id, InstallmentStatus $status, ?DateTimeImmutable $payDate): void;

    /** The daily routine: flags the installments past due as overdue and returns how many were flagged. */
    public function markOverdue(): int;
}
