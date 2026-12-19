<?php

declare(strict_types=1);

namespace Patylook\Services;

use Patylook\Contracts\OrderRepositoryInterface;
use Patylook\Contracts\PaymentTypeRepositoryInterface;
use Patylook\Contracts\PublicOrderServiceInterface;
use Patylook\Dto\PublicInstallment;
use Patylook\Dto\PublicOrder;
use Patylook\Exceptions\NotFoundException;
use Patylook\Models\Money;
use Patylook\Models\OrderInstallment;
use Patylook\Models\OrderItem;

final class PublicOrderService implements PublicOrderServiceInterface
{
    /** 16 random bytes in hex. */
    private const TOKEN_FORMAT = '/^[0-9a-f]{32}$/D';

    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly PaymentTypeRepositoryInterface $payments,
    ) {
    }

    public function linkToken(int $orderId): string
    {
        $this->orders->findById($orderId);
        $token = $this->orders->publicToken($orderId);
        if ($token === null) {
            $this->orders->assignPublicToken($orderId, bin2hex(random_bytes(16)));
            // Whoever got there first wins when two requests race: everyone reads the stored one.
            $token = $this->orders->publicToken($orderId);
        }
        return $token ?? throw new NotFoundException();
    }

    public function summary(string $token): PublicOrder
    {
        if (preg_match(self::TOKEN_FORMAT, $token) !== 1) {
            throw new NotFoundException();
        }
        $order = $this->orders->findById($this->orders->findIdByPublicToken($token) ?? throw new NotFoundException());

        $installments = array_map(
            static fn (OrderInstallment $i): PublicInstallment => new PublicInstallment($i->installmentNumber, $i->installmentCount, $i->dueDate, $i->amount, $i->status, $i->payDate),
            $order->installmentPlan,
        );
        $installmentsTotal = array_reduce($installments, static fn (Money $sum, PublicInstallment $i): Money => $sum->plus($i->amount), Money::zero());

        // A combined payment is the down payment (first type) plus the installments (second type).
        $combined = $order->isCombined();
        $paymentTypeName = $combined ? $this->payments->findById($order->secondPaymentTypeId ?? 0)->name : $order->paymentTypeName;

        return new PublicOrder(
            number: $order->id,
            customerName: $order->customerName,
            productNames: array_values(array_unique(array_map(static fn (OrderItem $i): string => $i->productName, $order->items))),
            paymentTypeName: $paymentTypeName,
            status: $order->status,
            createdAt: $order->createdAt,
            installments: $installments,
            installmentsTotal: $installmentsTotal,
            subtotal: $order->subtotal,
            paymentAddition: $order->paymentAddition,
            discount: $order->discount,
            total: $order->total,
            downPaymentTypeName: $combined ? $this->payments->findById($order->paymentTypeId)->name : null,
            downPayment: $combined ? $order->partialPayment : null,
        );
    }
}
