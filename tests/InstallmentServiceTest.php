<?php

declare(strict_types=1);

namespace Patylook\Tests;

use DateTimeImmutable;
use Patylook\Dto\PaidInstallment;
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

    private function add(int $id, int $orderId, string $customer, string $due, InstallmentStatus $status = InstallmentStatus::Open, OrderStatus $orderStatus = OrderStatus::Open, ?int $number = null, int $cents = 5000, int $count = 2): void
    {
        $this->repo->items[$id] = new OrderInstallment(
            id: $id,
            orderId: $orderId,
            installmentNumber: $number ?? $id,
            dueDate: new DateTimeImmutable($due),
            amount: new Money($cents),
            status: $status,
            customerName: $customer,
            installmentCount: $count,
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

        $this->service->changeStatus(1, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-05'));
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

    /** Order 9: four installments of 100,00 each, ids 11 to 14. */
    private function addFourInstallments(): void
    {
        for ($n = 1; $n <= 4; $n++) {
            $this->add(10 + $n, 9, 'Lia', sprintf('2027-%02d-10', $n), number: $n, cents: 10000, count: 4);
        }
    }

    /** @return list<int> the amounts in cents of the order 9 installments, by number */
    private function amounts(): array
    {
        return array_map(static fn (OrderInstallment $i): int => $i->amount->cents, $this->repo->findByOrder(9));
    }

    public function testPlanListsEveryInstallmentOfTheOrderInOrder(): void
    {
        $this->addFourInstallments();
        $this->service->changeStatus(11, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'));
        $plan = $this->service->plan(9);
        $this->assertSame([1, 2, 3, 4], array_map(fn (OrderInstallment $i): int => $i->installmentNumber, $plan));
        $this->assertSame([InstallmentStatus::Paid, InstallmentStatus::Open, InstallmentStatus::Open, InstallmentStatus::Open], array_map(fn (OrderInstallment $i): InstallmentStatus => $i->status, $plan), 'pagas e em aberto juntas');
    }

    public function testInstallmentIsLockedUntilThePreviousOnesArePaid(): void
    {
        $this->addFourInstallments();
        $second = $this->service->get(12);
        $this->assertSame(1, $second->firstPendingBefore($this->service->plan(9))?->installmentNumber);

        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->changeStatus(12, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'), new Money(12000)));
        $this->assertTrue($e->has('status'), 'segunda parcela só depois da primeira');
        $this->assertSame([10000, 10000, 10000, 10000], $this->amounts(), 'nada foi gravado');
        $this->assertSame(InstallmentStatus::Open, $this->repo->items[12]->status);

        $this->service->changeStatus(11, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'));
        $this->assertSame(null, $this->service->get(12)->firstPendingBefore($this->service->plan(9)), 'liberada');
        $this->service->changeStatus(12, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-21'));
        $this->assertSame(InstallmentStatus::Paid, $this->repo->items[12]->status);
    }

    public function testPayingADifferentAmountSplitsTheBalanceAmongTheFollowingInstallments(): void
    {
        $this->addFourInstallments();
        $this->service->changeStatus(11, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'), new Money(25000));
        $this->assertSame([25000, 5000, 5000, 5000], $this->amounts(), 'pagou a mais: as outras diminuem');
        $this->assertSame(40000, array_sum($this->amounts()), 'o total do pedido não muda');

        $this->service->changeStatus(12, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-21'), new Money(2000));
        $this->assertSame([25000, 2000, 6500, 6500], $this->amounts(), 'pagou a menos: o saldo é dividido');

        $this->service->changeStatus(13, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-22'), new Money(6000));
        $this->assertSame([25000, 2000, 6000, 7000], $this->amounts());
    }

    public function testBalanceLeftoverCentsGoToTheLastFollowingInstallment(): void
    {
        $this->addFourInstallments();
        $this->service->changeStatus(11, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'), new Money(9999));
        $this->assertSame([9999, 10000, 10000, 10001], $this->amounts());
        $this->service->changeStatus(12, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-21'), new Money(15000));
        $this->assertSame([9999, 15000, 7500, 7501], $this->amounts());
        $this->assertSame(40000, array_sum($this->amounts()));
    }

    public function testAmountCannotExceedTheBalanceOrBeEmpty(): void
    {
        $this->addFourInstallments();
        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->changeStatus(11, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'), new Money(39999)));
        $this->assertTrue($e->has('amount'), 'não sobra 0,01 para cada parcela restante');
        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->changeStatus(11, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'), new Money(0)));
        $this->assertTrue($e->has('amount'));
        $this->assertSame([10000, 10000, 10000, 10000], $this->amounts());
        $this->assertSame(InstallmentStatus::Open, $this->repo->items[11]->status);
    }

    public function testLastInstallmentAmountJustChanges(): void
    {
        $this->addFourInstallments();
        foreach ([11, 12, 13] as $id) {
            $this->service->changeStatus($id, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'));
        }
        $this->service->changeStatus(14, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'), new Money(12000));
        $this->assertSame([10000, 10000, 10000, 12000], $this->amounts());
    }

    public function testPaidInstallmentCannotBeReopenedWhileTheNextOnesArePaid(): void
    {
        $this->addFourInstallments();
        $this->service->changeStatus(11, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'));
        $this->service->changeStatus(12, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-21'));
        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->changeStatus(11, InstallmentStatus::Open, null));
        $this->assertTrue($e->has('status'));
        $this->assertSame(InstallmentStatus::Paid, $this->repo->items[11]->status);
        $this->service->changeStatus(12, InstallmentStatus::Open, null);
        $this->service->changeStatus(11, InstallmentStatus::Open, null);
        $this->assertSame(InstallmentStatus::Open, $this->repo->items[11]->status);
    }

    public function testPaidReportFiltersByPaymentDateAndAppliesTheOrderPercentagesToEachAmountPaid(): void
    {
        $this->addFourInstallments();
        $this->repo->orders[9] = ['cost' => new Money(10000), 'total' => new Money(40000)]; // cost 25%, gain 75%
        $this->service->changeStatus(11, InstallmentStatus::Paid, new DateTimeImmutable('2026-11-20'), new Money(25000)); // the others become 50,00
        foreach ([12 => '2026-11-21', 13 => '2026-11-23', 14 => '2026-11-24'] as $id => $day) {
            $this->service->changeStatus($id, InstallmentStatus::Paid, new DateTimeImmutable($day));
        }
        $this->add(20, 5, 'Ana', '2026-11-30'); // open: never listed

        $all = $this->service->listPaid(1, null, null);
        $this->assertSame([14, 13, 12, 11], array_map(fn (PaidInstallment $p): int => $p->installment->id, $all->page->items), 'último pagamento primeiro');
        $this->assertSame([40000, 10000, 30000], [$all->amount->cents, $all->cost->cents, $all->gain->cents]);
        $byInstallment = array_reverse($all->page->items);
        $this->assertSame([25000, 5000, 5000, 5000], array_map(fn (PaidInstallment $p): int => $p->installment->amount->cents, $byInstallment));
        $this->assertSame([6250, 1250, 1250, 1250], array_map(fn (PaidInstallment $p): int => $p->cost()->cents, $byInstallment), 'custo proporcional ao valor pago');
        $this->assertSame([18750, 3750, 3750, 3750], array_map(fn (PaidInstallment $p): int => $p->gain()->cents, $byInstallment), 'ganho proporcional ao valor pago');

        $period = $this->service->listPaid(1, new DateTimeImmutable('2026-11-20'), new DateTimeImmutable('2026-11-21'));
        $this->assertSame([12, 11], array_map(fn (PaidInstallment $p): int => $p->installment->id, $period->page->items), 'pela data do pagamento, inclusive nas pontas');
        $this->assertSame(2, $period->page->total);
        $this->assertSame([30000, 7500, 22500], [$period->amount->cents, $period->cost->cents, $period->gain->cents], 'somas só do período');

        $this->assertSame([], $this->service->listPaid(1, new DateTimeImmutable('2026-12-01'), null)->page->items);
    }

    public function testPaidInstallmentCostIsRoundedToTheCentAndGainIsWhatRemains(): void
    {
        $installment = new OrderInstallment(amount: new Money(5000), installmentNumber: 1, installmentCount: 3);
        $paid = new PaidInstallment($installment, new Money(10001), new Money(30000));
        $this->assertSame([1667, 3333], [$paid->cost()->cents, $paid->gain()->cents], '50,00 x 33,34% de custo');
        $this->assertSame(5000, $paid->cost()->plus($paid->gain())->cents, 'custo + ganho = valor pago');
        $this->assertSame([0, 5000], [(new PaidInstallment($installment))->cost()->cents, (new PaidInstallment($installment))->gain()->cents], 'sem total do pedido: sem custo');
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
