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
use Patylook\Dto\PaidInstallmentReport;
use Patylook\Exceptions\ValidationException;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\Money;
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

    public function listPaid(int $page, ?DateTimeImmutable $from, ?DateTimeImmutable $to): PaidInstallmentReport
    {
        [$page, $params] = Pagination::params($page, '');
        $result = $this->installments->listPaid($params, $from, $to);
        $amount = $cost = $gain = 0;
        foreach ($this->installments->allPaid($from, $to) as $paid) {
            $amount += $paid->installment->amount->cents;
            $cost += $paid->cost()->cents;
            $gain += $paid->gain()->cents;
        }
        return new PaidInstallmentReport(Pagination::page($result->items, $result->total, $page), new Money($amount), new Money($cost), new Money($gain));
    }

    public function get(int $id): OrderInstallment
    {
        return $this->installments->findById($id);
    }

    public function plan(int $orderId): array
    {
        return $this->installments->findByOrder($orderId);
    }

    public function changeStatus(int $id, InstallmentStatus $status, ?DateTimeImmutable $payDate, ?Money $amount = null): void
    {
        $today = $this->clock->now()->setTime(0, 0);
        if ($status === InstallmentStatus::Overdue) {
            throw ValidationException::single('status', 'Status inválido');
        }
        if ($amount !== null && ($amount->cents <= 0 || $amount->cents > Money::MAX)) {
            throw ValidationException::single('amount', 'Informe um valor maior que zero');
        }
        if ($status === InstallmentStatus::Paid) {
            if ($payDate === null) {
                throw ValidationException::single('pay_date', 'Informe a data do pagamento');
            }
            if ($payDate > $today) {
                throw ValidationException::single('pay_date', 'A data do pagamento não pode ser futura');
            }
        }

        $this->tx->run(function () use ($id, $status, $payDate, $amount, $today): void {
            $installment = $this->installments->findById($id);
            $plan = $this->installments->findByOrder($installment->orderId);

            $pending = $installment->firstPendingBefore($plan);
            if ($pending !== null) {
                throw ValidationException::single('status', sprintf('Pague antes a parcela %d.', $pending->installmentNumber));
            }
            if ($installment->status === InstallmentStatus::Paid && $status !== InstallmentStatus::Paid && $this->hasPaidAfter($installment, $plan)) {
                throw ValidationException::single('status', 'Não é possível reabrir: há parcelas seguintes já pagas.');
            }
            if ($amount !== null && !$amount->equals($installment->amount)) {
                $this->changeAmount($installment, $plan, $amount);
            }

            if ($status === InstallmentStatus::Paid) {
                $this->installments->updateStatus($id, $status, $payDate);
                return;
            }
            $late = $installment->dueDate < $today;
            $this->installments->updateStatus($id, $late ? InstallmentStatus::Overdue : InstallmentStatus::Open, null);
        });
    }

    /**
     * Saves the new amount and splits what is still owed (the order's installments total minus the other paid ones
     * and this one) evenly among the unpaid installments that follow, the cents left over going to the last of them.
     * The last installment has none after it, so its amount simply changes.
     *
     * @param list<OrderInstallment> $plan
     */
    private function changeAmount(OrderInstallment $installment, array $plan, Money $amount): void
    {
        $following = array_values(array_filter(
            $plan,
            static fn (OrderInstallment $o): bool => $o->installmentNumber > $installment->installmentNumber && $o->status !== InstallmentStatus::Paid,
        ));
        if ($following !== []) {
            $total = 0;
            $paidElsewhere = 0;
            foreach ($plan as $o) {
                $total += $o->amount->cents;
                if ($o->id !== $installment->id && $o->status === InstallmentStatus::Paid) {
                    $paidElsewhere += $o->amount->cents;
                }
            }
            $owed = $total - $paidElsewhere - $amount->cents;
            $count = count($following);
            if ($owed < $count) {
                throw ValidationException::single('amount', sprintf('O valor excede o saldo devedor (máximo %s).', new Money($total - $paidElsewhere - $count)));
            }
            $base = intdiv($owed, $count);
            $leftover = $owed - $base * $count;
            foreach ($following as $index => $o) {
                $this->installments->updateAmount($o->id, new Money($index === $count - 1 ? $base + $leftover : $base));
            }
        }
        $this->installments->updateAmount($installment->id, $amount);
    }

    /** @param list<OrderInstallment> $plan */
    private function hasPaidAfter(OrderInstallment $installment, array $plan): bool
    {
        foreach ($plan as $o) {
            if ($o->installmentNumber > $installment->installmentNumber && $o->status === InstallmentStatus::Paid) {
                return true;
            }
        }
        return false;
    }

    public function markOverdue(): int
    {
        return $this->installments->markOverdue($this->clock->now()->setTime(0, 0));
    }
}
