<?php

declare(strict_types=1);

namespace Patylook\Tests;

use DateTimeImmutable;
use Patylook\Exceptions\NotFoundException;
use Patylook\Exceptions\ValidationException;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\Money;
use Patylook\Models\OrderInstallment;
use Patylook\Models\OrderStatus;
use Patylook\Services\OrderInstallmentService;
use Patylook\Tests\Fakes\FakeClock;
use Patylook\Tests\Fakes\FakeInstallments;
use Patylook\Tests\Fakes\FakeTransactions;

/** FakeClock is 2026-11-24. */
final class InstallmentServiceTest extends TestCase
{
    private OrderInstallmentService $service;
    private FakeInstallments $repo;

    protected function setUp(): void
    {
        $this->repo = new FakeInstallments();
        $this->add(1, 1, 'Maria', '2026-12-10');
        $this->add(2, 1, 'Maria', '2026-11-10'); // already past due
        $this->add(3, 2, 'Joana', '2026-11-24'); // due today: not late yet
        $this->add(4, 3, 'Maria Clara', '2026-10-01', orderStatus: OrderStatus::Canceled);
        $this->service = new OrderInstallmentService($this->repo, new FakeTransactions($this->repo), new FakeClock());
    }

    private function add(int $id, int $orderId, string $customer, string $due, InstallmentStatus $status = InstallmentStatus::Open, OrderStatus $orderStatus = OrderStatus::Open): void
    {
        $this->repo->items[$id] = new OrderInstallment(
            id: $id,
            orderId: $orderId,
            installmentNumber: $id,
            dueDate: new DateTimeImmutable($due),
            amount: new Money(5000),
            status: $status,
            customerName: $customer,
            installmentCount: 2,
            orderStatus: $orderStatus,
        );
    }

    public function testListIsOrderedByDueDateAndFiltered(): void
    {
        $page = $this->service->list(1, null, '', null, null, null);
        $this->assertSame([4, 2, 3, 1], array_map(fn (OrderInstallment $i): int => $i->id, $page->items), 'vencimento mais próximo primeiro');
        $this->assertSame(4, $page->total);

        $this->assertSame([2, 1], array_map(fn (OrderInstallment $i): int => $i->id, $this->service->list(1, 1, '', null, null, null)->items), 'por pedido');
        $this->assertSame([4, 2, 1], array_map(fn (OrderInstallment $i): int => $i->id, $this->service->list(1, null, 'maria', null, null, null)->items), 'por cliente (parte do nome)');
        $this->assertSame([], array_map(fn (OrderInstallment $i): int => $i->id, $this->service->list(1, 1, 'joana', null, null, null)->items), 'pedido e cliente juntos');
        $this->assertSame(0, $this->service->list(1, 0, '', null, null, null)->total, 'pedido inválido não lista nada');
    }

    public function testPayingRecordsThePaymentDate(): void
    {
        $paid = new DateTimeImmutable('2026-11-20');
        $this->service->changeStatus(1, InstallmentStatus::Paid, $paid);
        $this->assertSame(InstallmentStatus::Paid, $this->repo->items[1]->status);
        $this->assertSame('2026-11-20', $this->repo->items[1]->payDate?->format('Y-m-d'));

        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->changeStatus(3, InstallmentStatus::Paid, null));
        $this->assertTrue($e->has('pay_date'), 'data obrigatória ao pagar');
        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->changeStatus(3, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-25')));
        $this->assertTrue($e->has('pay_date'), 'data futura recusada');
        $this->assertSame(InstallmentStatus::Open, $this->repo->items[3]->status);
    }

    public function testReopeningClearsThePaymentDateAndKeepsLateOnesOverdue(): void
    {
        $this->service->changeStatus(1, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'));
        $this->service->changeStatus(1, InstallmentStatus::Open, null);
        $this->assertSame(InstallmentStatus::Open, $this->repo->items[1]->status, 'ainda não venceu');
        $this->assertSame(null, $this->repo->items[1]->payDate);

        $this->service->changeStatus(2, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-12'));
        $this->service->changeStatus(2, InstallmentStatus::Open, null);
        $this->assertSame(InstallmentStatus::Overdue, $this->repo->items[2]->status, 'reaberta depois do vencimento');
        $this->assertSame(null, $this->repo->items[2]->payDate);
    }

    public function testUserCannotSetOverdueOrChangeUnknownInstallments(): void
    {
        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->changeStatus(1, InstallmentStatus::Overdue, null));
        $this->assertTrue($e->has('status'));
        $this->assertSame(InstallmentStatus::Open, $this->repo->items[1]->status);
        $this->assertThrows(NotFoundException::class, fn () => $this->service->changeStatus(99, InstallmentStatus::Open, null));
        $this->assertFalse(in_array(InstallmentStatus::Overdue, InstallmentStatus::selectable(), true), 'atrasado não aparece na combo');
    }

    public function testDailyRoutineMarksOnlyOpenPastDueInstallmentsOfLiveOrders(): void
    {
        $this->add(5, 4, 'Ana', '2026-10-15', InstallmentStatus::Paid);
        $this->assertSame(1, $this->service->markOverdue(), 'só a do dia 10/11 (hoje não é atraso; paga e pedido cancelado ficam)');
        $this->assertSame(InstallmentStatus::Overdue, $this->repo->items[2]->status);
        $this->assertSame(InstallmentStatus::Open, $this->repo->items[3]->status);
        $this->assertSame(InstallmentStatus::Open, $this->repo->items[4]->status, 'pedido cancelado');
        $this->assertSame(InstallmentStatus::Paid, $this->repo->items[5]->status);
        $this->assertSame(0, $this->service->markOverdue(), 'rodar de novo não altera nada');
    }
}
