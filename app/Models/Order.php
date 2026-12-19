<?php

declare(strict_types=1);

namespace Patylook\Models;

use DateTimeImmutable;
use Patylook\Exceptions\ValidationException;
use Patylook\Support\Str;

final class Order
{
    private const MAX_NOTES = 2000;

    /** Highest day of the month an installment can fall due on; shorter months fall back to their last day. */
    public const MAX_DUE_DAY = 31;

    /** Most installments a credit order accepts. */
    public const MAX_INSTALLMENTS = 24;

    /**
     * @param list<OrderItem> $items
     */
    public function __construct(
        public int $id = 0,
        public int $userId = 0,
        public int $customerId = 0,
        public int $paymentTypeId = 0,
        public OrderStatus $status = OrderStatus::Open,
        public Money $subtotal = new Money(0),
        public Money $discount = new Money(0),
        public Money $paymentAddition = new Money(0),
        public Money $total = new Money(0),
        public string $notes = '',
        /** Number of installments; only credit payments have one (null otherwise). */
        public ?int $installments = null,
        public ?DateTimeImmutable $createdAt = null,
        public array $items = [],
        /** Day of the month the installments fall due on; only credit payments have one (null otherwise). */
        public ?int $dueDay = null,
        /** @var list<OrderInstallment> */
        public array $installmentPlan = [],
        public string $userName = '', // read-only projections
        public string $customerName = '',
        public string $paymentTypeName = '',
        /** Sum of quantity x unit cost of the items, as snapshotted at creation. */
        public Money $cost = new Money(0),
        /** Second payment type ID for combined payments (null for single payment). */
        public ?int $secondPaymentTypeId = null,
        /** Amount paid with the first payment type in a combined payment (null for single payment). */
        public ?Money $partialPayment = null,
    ) {
    }

    /** What the order really earns: the final total minus what its products cost. */
    public function profit(): Money
    {
        return $this->total->minus($this->cost);
    }

    /** Whether the order is paid in installments (a credit payment, alone or as the second half of a combined one). */
    public function isCredit(): bool
    {
        return $this->installments !== null;
    }

    public function isCombined(): bool
    {
        return $this->secondPaymentTypeId !== null;
    }

    /** What the installments split: the final total, less the down payment of a combined payment. */
    public function financedAmount(): Money
    {
        return $this->partialPayment === null ? $this->total : $this->total->minus($this->partialPayment);
    }

    /** The value of each installment but the first: the financed amount (after discount and surcharge) split evenly, rounded down to the cent. */
    public function installmentValue(): ?Money
    {
        if ($this->installments === null || $this->installments < 1) {
            return null;
        }
        return new Money(intdiv($this->financedAmount()->cents, $this->installments));
    }

    /**
     * Splits the total into installments, the cents left over going to the first one. The first falls due
     * on $dueDay of the month after $orderDate and each next one a month later, clamped to the month's last day.
     * Requires a calculated order with valid installments and due day.
     */
    public function planInstallments(DateTimeImmutable $orderDate): void
    {
        $this->installmentPlan = [];
        if ($this->installments === null || $this->dueDay === null) {
            return;
        }
        $financed = $this->financedAmount()->cents;
        $base = intdiv($financed, $this->installments);
        $leftover = $financed - $base * $this->installments;
        $firstOfMonth = $orderDate->setTime(0, 0)->modify('first day of this month');
        for ($n = 1; $n <= $this->installments; $n++) {
            $month = $firstOfMonth->modify(sprintf('+%d months', $n));
            $day = min($this->dueDay, (int) $month->format('t'));
            $this->installmentPlan[] = new OrderInstallment(
                installmentNumber: $n,
                dueDate: $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $day),
                amount: new Money($n === 1 ? $base + $leftover : $base),
            );
        }
    }

    public function normalize(): void
    {
        $this->notes = Str::trim($this->notes);
    }

    /**
     * Validates the order and derives subtotal, payment addition and total.
     * The payment surcharge applies over the subtotal; the order discount is taken off the result, so
     * it is exactly the amount subtracted from the final value (surcharge included).
     *
     * @throws ValidationException
     */
    public function calculate(Percent $surcharge, bool $creditPayment = false): void
    {
        $v = new ValidationException();
        if (!$creditPayment) {
            $this->installments = null;
            $this->dueDay = null;
        } elseif ($this->installments === null || $this->installments < 1 || $this->installments > self::MAX_INSTALLMENTS) {
            $v->add('installments', sprintf('Informe a quantidade de parcelas (de 1 a %d)', self::MAX_INSTALLMENTS));
        }
        if ($creditPayment && ($this->dueDay === null || $this->dueDay < 1 || $this->dueDay > self::MAX_DUE_DAY)) {
            $v->add('due_day', sprintf('Informe o dia de vencimento (de 1 a %d)', self::MAX_DUE_DAY));
        }
        if ($this->customerId <= 0) {
            $v->add('customer_id', 'Cliente é obrigatório');
        }
        if ($this->paymentTypeId <= 0) {
            $v->add('payment_type_id', 'Forma de pagamento é obrigatória');
        }
        if ($this->isCombined()) {
            if ($this->secondPaymentTypeId <= 0 || $this->secondPaymentTypeId === $this->paymentTypeId) {
                $v->add('second_payment_type_id', 'Informe uma segunda forma de pagamento diferente da primeira');
            }
            if ($this->partialPayment === null || $this->partialPayment->cents <= 0) {
                $v->add('partial_payment', 'Informe o valor de entrada');
            }
        } else {
            $this->secondPaymentTypeId = null;
            $this->partialPayment = null;
        }
        Rules::optionalText($v, 'notes', 'Observações', $this->notes, self::MAX_NOTES);
        if ($this->items === []) {
            $v->add('items', 'Adicione ao menos um produto');
        }

        $seen = [];
        $subtotal = Money::zero();
        foreach ($this->items as $it) {
            if ($it->productId <= 0) {
                $v->add('items', 'Produto inválido');
            } elseif (isset($seen[$it->productId])) {
                $v->add('items', 'Produto repetido no pedido');
            } elseif ($it->quantity <= 0) {
                $v->add('items', 'Quantidade deve ser maior que zero');
            } elseif ($it->discount->isNegative() || $it->discount->cents > $it->gross()->cents) {
                $v->add('items', 'Desconto do item deve estar entre zero e o valor do item');
            }
            $seen[$it->productId] = true;
            $subtotal = $subtotal->plus($it->total());
        }
        // In a combined payment the surcharge applies only over what the down payment leaves over.
        $surchargeBase = $subtotal;
        if ($this->partialPayment !== null) {
            $surchargeBase = $subtotal->minus($this->partialPayment);
            if ($surchargeBase->isNegative()) {
                $surchargeBase = Money::zero();
            }
        }
        $addition = $surchargeBase->percent($surcharge);
        $beforeDiscount = $subtotal->plus($addition);
        if ($this->discount->isNegative() || $this->discount->cents > $beforeDiscount->cents) {
            $v->add('discount', 'Desconto deve estar entre zero e o valor final com acréscimo (' . $beforeDiscount . ')');
        }
        if ($this->partialPayment !== null && $this->partialPayment->cents > 0
            && $beforeDiscount->minus($this->discount)->cents <= $this->partialPayment->cents) {
            $v->add('partial_payment', 'O valor de entrada deve ser menor que o total do pedido');
        }
        $v->throwIfAny();

        $this->subtotal = $subtotal;
        $this->paymentAddition = $addition;
        $this->total = $beforeDiscount->minus($this->discount);
    }
}
