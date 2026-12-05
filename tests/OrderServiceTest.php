<?php

declare(strict_types=1);

namespace Patylook\Tests;

use DateTimeImmutable;

use Patylook\Dto\CreateOrderInput;
use Patylook\Dto\OrderItemInput;
use Patylook\Exceptions\InvalidTransitionException;
use Patylook\Exceptions\ValidationException;
use Patylook\Models\Customer;
use Patylook\Models\Money;
use Patylook\Models\OrderStatus;
use Patylook\Models\PaymentCategory;
use Patylook\Models\PaymentType;
use Patylook\Models\Percent;
use Patylook\Models\Pricebook;
use Patylook\Models\Product;
use Patylook\Models\User;
use Patylook\Services\OrderService;
use Patylook\Tests\Fakes\FakeClock;
use Patylook\Tests\Fakes\FakeCustomers;
use Patylook\Tests\Fakes\FakeOrders;
use Patylook\Tests\Fakes\FakePayments;
use Patylook\Tests\Fakes\FakePrices;
use Patylook\Tests\Fakes\FakeProducts;
use Patylook\Tests\Fakes\FakeTransactions;

final class OrderServiceTest extends TestCase
{
    private OrderService $service;
    private FakeProducts $products;
    private FakeOrders $orders;
    private User $seller;

    protected function setUp(): void
    {
        $this->products = new FakeProducts(
            new Product(id: 1, name: 'Camiseta', sku: 'CAM-1', isActive: true, stock: 10),
            new Product(id: 2, name: 'Caneca', sku: 'CAN-1', isActive: true, stock: 3),
            new Product(id: 3, name: 'Sem preço', sku: 'SP-1', isActive: true, stock: 5),
            new Product(id: 4, name: 'Inativo', sku: 'IN-1', isActive: false, stock: 5),
        );
        $prices = new FakePrices();
        $prices->byProduct = [
            1 => new Pricebook(id: 11, productId: 1, productCost: new Money(3000), packagingCost: new Money(500), finalPrice: new Money(5250)),
            2 => new Pricebook(id: 12, productId: 2, productCost: new Money(1000), finalPrice: new Money(2000)),
            4 => new Pricebook(id: 14, productId: 4, productCost: new Money(1000), finalPrice: new Money(2000)),
        ];
        $customers = new FakeCustomers();
        $customers->items = [
            1 => new Customer(id: 1, name: 'Cliente', isActive: true),
            2 => new Customer(id: 2, name: 'Cliente inativo', isActive: false),
        ];
        $payments = new FakePayments();
        $payments->items = [
            1 => new PaymentType(id: 1, name: 'Cartão', surchargePercent: new Percent(500)),
            2 => new PaymentType(id: 2, name: 'PIX'),
            3 => new PaymentType(id: 3, name: 'Crédito', category: PaymentCategory::Credit),
        ];
        $this->orders = new FakeOrders();
        $this->service = new OrderService(
            $this->orders,
            $this->products,
            $prices,
            $customers,
            $payments,
            new FakeTransactions($this->products, $this->orders),
            new FakeClock(),
        );
        $this->seller = new User(id: 9);
    }

    /** @param list<array{0: int, 1: int, 2?: int}> $items product, quantity, item discount */
    private function input(int $customer, int $payment, array $items, int $discount = 0, string $notes = '', ?int $installments = null, ?int $dueDay = null): CreateOrderInput
    {
        return new CreateOrderInput(
            $customer,
            $payment,
            new Money($discount),
            $notes,
            array_map(fn (array $i): OrderItemInput => new OrderItemInput($i[0], $i[1], new Money($i[2] ?? 0)), $items),
            $installments,
            $dueDay,
        );
    }

    public function testInstallmentsOnlyForCreditPayments(): void
    {
        // Credit: the installments are required and kept; the value is the final total split evenly.
        $order = $this->service->create($this->seller, $this->input(1, 3, [[1, 1]], 0, '', 3, 10));
        $this->assertSame(3, $order->installments);
        $this->assertSame(5250, $order->total->cents);
        $this->assertSame(1750, $order->installmentValue()?->cents, 'total / 3');
        $this->assertSame(10, $order->dueDay);

        // Not credit: whatever was sent is dropped.
        $order = $this->service->create($this->seller, $this->input(1, 2, [[1, 1]], 0, '', 5, 10));
        $this->assertSame(null, $order->installments);
        $this->assertSame(null, $order->dueDay);
        $this->assertSame([], $order->installmentPlan);
        $this->assertSame(null, $order->installmentValue());

        foreach ([null, 0, 25, -1] as $bad) {
            $this->setUp();
            $e = $this->assertThrows(ValidationException::class, fn () => $this->service->create($this->seller, $this->input(1, 3, [[1, 1]], 0, '', $bad, 10)), 'parcelas ' . var_export($bad, true));
            $this->assertTrue($e->has('installments'));
            $this->assertSame([], $this->orders->items, 'nada persistido');
        }
    }

    public function testInstallmentPlanSplitsTotalAndSchedulesDueDates(): void
    {
        // 210,00 in 4 on day 10, ordered 2026-11-24 (FakeClock): first falls due next month.
        $order = $this->service->create($this->seller, $this->input(1, 3, [[1, 4]], 0, '', 4, 10));
        $plan = $this->orders->items[$order->id]->installmentPlan;
        $this->assertSame(4, count($plan));
        $this->assertSame([1, 2, 3, 4], array_map(fn ($i): int => $i->installmentNumber, $plan));
        $this->assertSame([5250, 5250, 5250, 5250], array_map(fn ($i): int => $i->amount->cents, $plan));
        $this->assertSame(['2026-12-10', '2027-01-10', '2027-02-10', '2027-03-10'], array_map(fn ($i): string => $i->dueDate->format('Y-m-d'), $plan));

        // The remainder goes to the first installment: 72,50 / 3 = 24,16 + 0,02.
        $order = $this->service->create($this->seller, $this->input(1, 3, [[1, 1], [2, 1]], 0, '', 3, 10));
        $plan = $this->orders->items[$order->id]->installmentPlan;
        $this->assertSame([2418, 2416, 2416], array_map(fn ($i): int => $i->amount->cents, $plan));
        $this->assertSame(7250, array_sum(array_map(fn ($i): int => $i->amount->cents, $plan)));

        // Day 31 falls back to the last day of shorter months, without drifting later.
        $order = $this->service->create($this->seller, $this->input(1, 3, [[1, 1]], 0, '', 4, 31));
        $plan = $this->orders->items[$order->id]->installmentPlan;
        $this->assertSame(['2026-12-31', '2027-01-31', '2027-02-28', '2027-03-31'], array_map(fn ($i): string => $i->dueDate->format('Y-m-d'), $plan));
    }

    public function testDueDayIsRequiredForCreditPayments(): void
    {
        foreach ([null, 0, 32, -1] as $bad) {
            $this->setUp();
            $e = $this->assertThrows(ValidationException::class, fn () => $this->service->create($this->seller, $this->input(1, 3, [[1, 1]], 0, '', 3, $bad)), 'dia ' . var_export($bad, true));
            $this->assertTrue($e->has('due_day'));
            $this->assertSame([], $this->orders->items, 'nada persistido');
        }
    }

    public function testCreateOrderSnapshotsPricesAndReservesStock(): void
    {
        $order = $this->service->create($this->seller, $this->input(1, 1, [[2, 1], [1, 2, 250]], 500, ' obs '));
        // 2 x 52,50 - 2,50 = 102,50 ; + 1 x 20,00 = 122,50 ; +5% = 6,13 (round half up) = 128,63 ; - 5,00 = 123,63
        $this->assertSame(12250, $order->subtotal->cents);
        $this->assertSame(613, $order->paymentAddition->cents);
        $this->assertSame(12363, $order->total->cents);
        $this->assertSame(OrderStatus::Open, $order->status);
        $this->assertSame(9, $order->userId);
        $this->assertSame('obs', $order->notes);
        $this->assertSame(1, $order->items[0]->productId, 'itens ordenados por produto');
        $this->assertSame(5250, $order->items[0]->unitPrice->cents);
        $this->assertSame(3500, $order->items[0]->unitCost->cents);
        $this->assertSame(11, $order->items[0]->pricebookId);
        $this->assertSame(8, $this->products->items[1]->stock);
        $this->assertSame(2, $this->products->items[2]->stock);
    }

    public function testCreateOrderRejections(): void
    {
        $cases = [
            'inactive customer' => $this->input(2, 2, [[1, 1]]),
            'unknown customer' => $this->input(99, 2, [[1, 1]]),
            'unknown payment' => $this->input(1, 99, [[1, 1]]),
            'no items' => $this->input(1, 2, []),
            'no price' => $this->input(1, 2, [[3, 1]]),
            'inactive product' => $this->input(1, 2, [[4, 1]]),
            'unknown product' => $this->input(1, 2, [[99, 1]]),
            'zero quantity' => $this->input(1, 2, [[1, 0]]),
            'duplicate product' => $this->input(1, 2, [[1, 1], [1, 1]]),
            'discount too big' => $this->input(1, 2, [[1, 1]], 999999),
        ];
        foreach ($cases as $name => $input) {
            $this->setUp();
            $this->assertThrows(ValidationException::class, fn () => $this->service->create($this->seller, $input), $name);
            $this->assertSame([], $this->orders->items, "$name: nada persistido");
            $this->assertSame(10, $this->products->items[1]->stock, "$name: estoque intacto");
        }
    }

    public function testInsufficientStockRollsBack(): void
    {
        $e = $this->assertThrows(ValidationException::class, fn () => $this->service->create($this->seller, $this->input(1, 2, [[1, 5], [2, 4]])));
        $this->assertTrue($e->has('items'));
        $this->assertContains('Caneca', $e->fields()['items']);
        $this->assertSame(10, $this->products->items[1]->stock);
        $this->assertSame(3, $this->products->items[2]->stock);
        $this->assertSame([], $this->orders->items);
    }

    public function testListAndTotalsFilterByCreationDayAndSumCostAndGain(): void
    {
        $first = $this->service->create($this->seller, $this->input(1, 2, [[1, 2]])); // 105,00 ; cost 2 x 35,00 = 70,00
        $second = $this->service->create($this->seller, $this->input(1, 2, [[2, 2]])); // 40,00 ; cost 2 x 10,00 = 20,00
        $third = $this->service->create($this->seller, $this->input(1, 2, [[2, 1]])); // 20,00 ; cost 10,00
        $this->orders->items[$first->id]->createdAt = new DateTimeImmutable('2026-11-01 08:00:00');
        $this->orders->items[$second->id]->createdAt = new DateTimeImmutable('2026-11-10 23:59:59');
        $this->orders->items[$third->id]->createdAt = new DateTimeImmutable('2026-11-20 00:00:00');

        $this->assertSame(7000, $this->orders->items[$first->id]->cost->cents);
        $this->assertSame(3500, $this->orders->items[$first->id]->profit()->cents, 'ganho = total - custo');

        $all = $this->service->totals(null, '');
        $this->assertSame([16500, 10000, 6500], [$all->total->cents, $all->cost->cents, $all->profit()->cents], 'sem filtro soma todos');

        $from = new DateTimeImmutable('2026-11-05');
        $to = new DateTimeImmutable('2026-11-10');
        $ids = fn (array $orders): array => array_map(static fn ($o): int => $o->id, $orders);
        $this->assertSame([$second->id], $ids($this->service->list(1, null, '', $from, $to)->items), 'o dia final é inclusivo');
        $this->assertSame([$third->id, $second->id], $ids($this->service->list(1, null, '', $from)->items), 'só data inicial');
        $this->assertSame([$second->id, $first->id], $ids($this->service->list(1, null, '', null, $to)->items), 'só data final');

        $period = $this->service->totals(null, '', $from, $to);
        $this->assertSame([4000, 2000, 2000], [$period->total->cents, $period->cost->cents, $period->profit()->cents], 'totais só do período');
        $this->assertSame(0, $this->service->totals(null, '', new DateTimeImmutable('2027-01-01'))->total->cents, 'período vazio');
    }

    public function testChangeStatus(): void
    {
        $order = $this->service->create($this->seller, $this->input(1, 2, [[1, 4]]));
        $this->assertSame(6, $this->products->items[1]->stock);

        $this->service->changeStatus($order->id, OrderStatus::Completed);
        $this->assertSame(6, $this->products->items[1]->stock, 'concluir não mexe no estoque');
        $this->assertThrows(InvalidTransitionException::class, fn () => $this->service->changeStatus($order->id, OrderStatus::Open));
        $this->service->changeStatus($order->id, OrderStatus::Canceled);
        $this->assertSame(10, $this->products->items[1]->stock, 'cancelar devolve o estoque');
        $this->assertThrows(InvalidTransitionException::class, fn () => $this->service->changeStatus($order->id, OrderStatus::Canceled));
        $this->assertSame(10, $this->products->items[1]->stock, 'cancelar duas vezes não devolve duas vezes');
    }
}
