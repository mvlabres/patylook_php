<?php

declare(strict_types=1);

namespace Patylook\Services;

use DateTimeImmutable;
use Patylook\Contracts\ClockInterface;
use Patylook\Contracts\OrderInstallmentRepositoryInterface;
use Patylook\Contracts\OrderInstallmentServiceInterface;
use Patylook\Contracts\TransactionManagerInterface;
use Patylook\Dto\InstallmentFilter;
use Patylook\Dto\Page;
use Patylook\Exceptions\ValidationException;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\OrderInstallment;
use Patylook\Services\Support\Pagination;

final class OrderInstallmentService implements OrderInstallmentServiceInterface
{
    public function __construct(
        private readonly OrderInstallmentRepositoryInterface $installments,
        private readonly TransactionManagerInterface $tx,
        private readonly ClockInterface $clock,
    ) {
    }

    public function list(int $page, ?int $orderId, string $customer, ?InstallmentStatus $status, ?DateTimeImmutable $startDate = null, ?DateTimeImmutable $endDate = null): Page
    {
        [$page, $params] = Pagination::params($page, '');
        $result = $this->installments->list(new InstallmentFilter($params, $orderId, $customer, $status, $startDate, $endDate));
        return Pagination::page($result->items, $result->total, $page);
    }

    public function get(int $id): OrderInstallment
    {
        return $this->installments->findById($id);
    }

    public function changeStatus(int $id, InstallmentStatus $status, ?DateTimeImmutable $payDate): void
    {
        $today = $this->clock->now()->setTime(0, 0);
        if ($status === InstallmentStatus::Overdue) {
            throw ValidationException::single('status', 'Status inválido');
        }
        if ($status === InstallmentStatus::Paid) {
            if ($payDate === null) {
                throw ValidationException::single('pay_date', 'Informe a data do pagamento');
            }
            if ($payDate > $today) {
                throw ValidationException::single('pay_date', 'A data do pagamento não pode ser futura');
            }
        }

        $this->tx->run(function () use ($id, $status, $payDate, $today): void {
            $installment = $this->installments->findById($id);
            if ($status === InstallmentStatus::Paid) {
                $this->installments->updateStatus($id, $status, $payDate);
                return;
            }
            $late = $installment->dueDate < $today;
            $this->installments->updateStatus($id, $late ? InstallmentStatus::Overdue : InstallmentStatus::Open, null);
        });
    }

    public function markOverdue(): int
    {
        return $this->installments->markOverdue($this->clock->now()->setTime(0, 0));
    }
}
