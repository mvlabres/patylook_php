<?php

declare(strict_types=1);

namespace Patylook\Tests;

use DateTimeImmutable;
use Patylook\Exceptions\NotFoundException;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\Money;
use Patylook\Models\Order;
use Patylook\Models\OrderInstallment;
use Patylook\Models\OrderItem;
use Patylook\Models\OrderStatus;
use Patylook\Models\PaymentCategory;
use Patylook\Models\PaymentType;
use Patylook\Services\PublicOrderService;
use Patylook\Tests\Fakes\FakeOrders;
use Patylook\Tests\Fakes\FakePayments;

final class PublicOrderServiceTest extends TestCase
{
    private PublicOrderService $service;
    private FakeOrders $orders;

    protected function setUp(): void
    {
        $this->orders = new FakeOrders();
        $this->orders->items[8] = new Order(
            id: 8,
            userId: 3,
            customerId: 5,
            status: OrderStatus::Completed,
            subtotal: new Money(30000),
            discount: new Money(1000),
            paymentAddition: new Money(2000),
            total: new Money(31000),
            notes: 'observação interna',
            createdAt: new DateTimeImmutable('2026-11-01'),
            installmentPlan: [
                new OrderInstallment(id: 81, orderId: 8, installmentNumber: 1, dueDate: new DateTimeImmutable('2026-12-10'), amount: new Money(20000), status: InstallmentStatus::Paid, payDate: new DateTimeImmutable('2026-12-09'), installmentCount: 2),
                new OrderInstallment(id: 82, orderId: 8, installmentNumber: 2, dueDate: new DateTimeImmutable('2027-01-10'), amount: new Money(11000), installmentCount: 2),
            ],
            userName: 'Vendedora',
            customerName: 'Maria',
            paymentTypeName: 'Crediário',
            cost: new Money(12000),
            items: [
                new OrderItem(productId: 1, quantity: 2, productName: 'Vestido', productSku: 'V1'),
                new OrderItem(productId: 2, quantity: 1, productName: 'Blusa', productSku: 'B1'),
            ],
        );
        $payments = new FakePayments();
        $payments->items = [
            1 => new PaymentType(id: 1, name: 'PIX'),
            2 => new PaymentType(id: 2, name: 'Crediário', category: PaymentCategory::Credit),
        ];
        $this->service = new PublicOrderService($this->orders, $payments);
    }

    public function testSummaryListsProductNamesAndTheDownPaymentOfACombinedOrder(): void
    {
        $single = $this->service->summary($this->service->linkToken(8));
        $this->assertSame(['Vestido', 'Blusa'], $single->productNames);
        $this->assertSame(null, $single->downPaymentTypeName);
        $this->assertSame(null, $single->downPayment);

        $order = $this->orders->items[8];
        $order->paymentTypeId = 1;
        $order->secondPaymentTypeId = 2;
        $order->partialPayment = new Money(10000);
        $combined = $this->service->summary($this->service->linkToken(8));
        $this->assertSame(['PIX', 10000, 'Crediário'], [$combined->downPaymentTypeName, $combined->downPayment?->cents, $combined->paymentTypeName]);
    }

    public function testLinkTokenIsRandomStableAndOnlyForExistingOrders(): void
    {
        $token = $this->service->linkToken(8);
        $this->assertSame(1, preg_match('/^[0-9a-f]{32}$/', $token), '128 bits em hexadecimal');
        $this->assertSame($token, $this->service->linkToken(8), 'o mesmo link nas próximas vezes');
        $this->assertThrows(NotFoundException::class, fn () => $this->service->linkToken(99));

        $this->orders->items[9] = new Order(id: 9);
        $this->assertTrue($this->service->linkToken(9) !== $token, 'cada pedido tem o seu');
    }

    public function testSummaryHasOnlyWhatTheCustomerMaySee(): void
    {
        $summary = $this->service->summary($this->service->linkToken(8));
        $this->assertSame([8, 'Maria', 'Crediário'], [$summary->number, $summary->customerName, $summary->paymentTypeName]);
        $this->assertSame([20000, 11000], array_map(static fn ($i): int => $i->amount->cents, $summary->installments), 'parcelas em ordem, com os valores atuais');
        $this->assertSame([InstallmentStatus::Paid, InstallmentStatus::Open], array_map(static fn ($i): InstallmentStatus => $i->status, $summary->installments));
        $this->assertSame('2026-12-09', $summary->installments[0]->payDate?->format('Y-m-d'));
        $this->assertSame(null, $summary->installments[1]->payDate);
        $this->assertSame([31000, 30000, 2000, 1000, 31000], [$summary->installmentsTotal->cents, $summary->subtotal->cents, $summary->paymentAddition->cents, $summary->discount->cents, $summary->total->cents]);

        $exposed = array_keys(get_object_vars($summary));
        foreach (['notes', 'cost', 'userName', 'userId', 'customerId', 'items'] as $internal) {
            $this->assertFalse(in_array($internal, $exposed, true), "$internal não pode estar no resumo público");
        }
    }

    public function testAnythingButTheRealTokenIsNotFound(): void
    {
        $token = $this->service->linkToken(8);
        foreach (['', '8', 'abc', str_repeat('0', 32), strtoupper($token), $token . 'x', substr($token, 0, 31), "$token\n", '%27%20OR%201=1', "' OR '1'='1"] as $bad) {
            $this->assertThrows(NotFoundException::class, fn () => $this->service->summary($bad));
        }
    }
}
