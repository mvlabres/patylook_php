<?php

declare(strict_types=1);

namespace Patylook\Repositories\Mysql;

use DateTimeImmutable;
use Patylook\Contracts\OrderRepositoryInterface;
use Patylook\Dto\ListResult;
use Patylook\Dto\OrderFilter;
use Patylook\Dto\OrderSummary;
use Patylook\Dto\OrderTotals;
use Patylook\Exceptions\ConflictException;
use Patylook\Exceptions\NotFoundException;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\Money;
use Patylook\Models\Order;
use Patylook\Models\OrderInstallment;
use Patylook\Models\OrderItem;
use Patylook\Models\OrderStatus;
use Patylook\Support\Str;

final class MysqlOrderRepository extends MysqlRepository implements OrderRepositoryInterface
{
    /** Product cost of one order row: quantity x the unit cost snapshotted on each item. */
    private const COST = '(SELECT COALESCE(SUM(oi.quantity * oi.unit_cost), 0) FROM order_item oi WHERE oi.order_id = o.id)';

    private const SELECT = "SELECT o.id, o.user_id, o.customer_id, o.payment_type_id, o.status, o.subtotal, o.discount, "
        . "o.payment_addition, o.total, COALESCE(o.notes, '') AS notes, o.installments, o.second_payment_type_id, o.partial_payment, o.created_at, u.name AS user_name, "
        . "c.name AS customer_name, CONCAT_WS(' + ', pt.name, pt2.name) AS payment_type_name, " . self::COST . ' AS cost '
        . 'FROM orders o JOIN `user` u ON u.id = o.user_id JOIN customer c ON c.id = o.customer_id '
        . 'JOIN payment_type pt ON pt.id = o.payment_type_id '
        . 'LEFT JOIN payment_type pt2 ON pt2.id = o.second_payment_type_id ';

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Order
    {
        return new Order(
            id: (int) $row['id'],
            userId: (int) $row['user_id'],
            customerId: (int) $row['customer_id'],
            paymentTypeId: (int) $row['payment_type_id'],
            status: OrderStatus::from((string) $row['status']),
            subtotal: self::money($row['subtotal']),
            discount: self::money($row['discount']),
            paymentAddition: self::money($row['payment_addition']),
            total: self::money($row['total']),
            notes: (string) $row['notes'],
            installments: $row['installments'] === null ? null : (int) $row['installments'],
            secondPaymentTypeId: $row['second_payment_type_id'] === null ? null : (int) $row['second_payment_type_id'],
            partialPayment: $row['partial_payment'] === null ? null : self::money($row['partial_payment']),
            createdAt: $this->timestamp($row['created_at']),
            userName: (string) $row['user_name'],
            customerName: (string) $row['customer_name'],
            paymentTypeName: (string) $row['payment_type_name'],
            cost: self::money($row['cost']),
        );
    }

    public function create(Order $order): void
    {
        $this->db->execute(
            'INSERT INTO orders (user_id, customer_id, payment_type_id, status, subtotal, discount, payment_addition, total, notes, installments, second_payment_type_id, partial_payment) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $order->userId, $order->customerId, $order->paymentTypeId, $order->status->value,
                $order->subtotal->decimal(), $order->discount->decimal(), $order->paymentAddition->decimal(),
                $order->total->decimal(), self::nullString($order->notes), $order->installments,
                $order->secondPaymentTypeId, $order->partialPayment?->decimal(),
            ],
        );
        $order->id = $this->db->lastInsertId();

        foreach ($order->items as $item) {
            $this->db->execute(
                'INSERT INTO order_item (order_id, product_id, quantity, unit_price, unit_cost, discount, pricebook_id) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $order->id, $item->productId, $item->quantity, $item->unitPrice->decimal(),
                    $item->unitCost->decimal(), $item->discount->decimal(), $item->pricebookId,
                ],
            );
        }

        foreach ($order->installmentPlan as $installment) {
            $this->db->execute(
                'INSERT INTO order_installment (order_id, installment_number, due_date, amount, status) VALUES (?, ?, ?, ?, ?)',
                [$order->id, $installment->installmentNumber, self::dateParam($installment->dueDate), $installment->amount->decimal(), $installment->status->value],
            );
        }
    }

    public function findById(int $id): Order
    {
        $row = $this->db->selectOne(self::SELECT . 'WHERE o.id = ?', [$id]);
        if ($row === null) {
            throw new NotFoundException();
        }
        $order = $this->hydrate($row);

        $items = $this->db->select(
            'SELECT oi.product_id, oi.quantity, oi.unit_price, oi.unit_cost, oi.discount, oi.pricebook_id, '
            . 'p.name AS product_name, p.sku AS product_sku '
            . 'FROM order_item oi JOIN product p ON p.id = oi.product_id WHERE oi.order_id = ? ORDER BY p.name',
            [$id],
        );
        foreach ($items as $r) {
            $order->items[] = new OrderItem(
                productId: (int) $r['product_id'],
                quantity: (int) $r['quantity'],
                unitPrice: self::money($r['unit_price']),
                unitCost: self::money($r['unit_cost']),
                discount: self::money($r['discount']),
                pricebookId: $r['pricebook_id'] === null ? null : (int) $r['pricebook_id'],
                productName: (string) $r['product_name'],
                productSku: (string) $r['product_sku'],
            );
        }

        $installments = $this->db->select(
            'SELECT id, installment_number, due_date, amount, status, pay_date, created_at FROM order_installment '
            . 'WHERE order_id = ? ORDER BY installment_number',
            [$id],
        );
        foreach ($installments as $r) {
            $order->installmentPlan[] = new OrderInstallment(
                id: (int) $r['id'],
                orderId: $id,
                installmentNumber: (int) $r['installment_number'],
                dueDate: $this->date($r['due_date']) ?? new DateTimeImmutable(),
                amount: self::money($r['amount']),
                createdAt: $this->timestamp($r['created_at']),
                status: InstallmentStatus::from((string) $r['status']),
                payDate: $this->date($r['pay_date']),
                installmentCount: count($installments),
            );
        }
        return $order;
    }

    public function list(OrderFilter $filter): ListResult
    {
        [$where, $args] = $this->where($filter);
        $total = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM orders o JOIN customer c ON c.id = o.customer_id ' . $where,
            $args,
        );
        $rows = $this->db->select(
            self::SELECT . $where . 'ORDER BY o.id DESC LIMIT ? OFFSET ?',
            [...$args, $filter->params->limit, $filter->params->offset],
        );
        return new ListResult(array_map($this->hydrate(...), $rows), $total);
    }

    public function totals(OrderFilter $filter): OrderTotals
    {
        [$where, $args] = $this->where($filter);
        $row = $this->db->selectOne(
            'SELECT COALESCE(SUM(o.total), 0) AS total, COALESCE(SUM(' . self::COST . '), 0) AS cost '
            . 'FROM orders o JOIN customer c ON c.id = o.customer_id ' . $where,
            $args,
        ) ?? ['total' => '0', 'cost' => '0'];
        return new OrderTotals(self::money($row['total']), self::money($row['cost']));
    }

    /**
     * The WHERE clause (empty or ending in a space) and its arguments for a listing filter.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function where(OrderFilter $filter): array
    {
        $conditions = [];
        $args = [];
        if ($filter->status !== null) {
            $conditions[] = 'o.status = ?';
            $args[] = $filter->status->value;
        }
        $search = $filter->params->search;
        if ($search !== '') {
            $id = Str::toInt(str_starts_with($search, '#') ? substr($search, 1) : $search) ?? 0;
            $conditions[] = '(c.name LIKE ? OR o.id = ?)';
            array_push($args, self::likePattern($search), $id);
        }
        if ($filter->from !== null) {
            $conditions[] = 'o.created_at >= ?';
            $args[] = $filter->from->setTime(0, 0)->format('Y-m-d H:i:s');
        }
        if ($filter->to !== null) {
            $conditions[] = 'o.created_at < ?';
            $args[] = $filter->to->setTime(0, 0)->modify('+1 day')->format('Y-m-d H:i:s');
        }
        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions) . ' ', $args];
    }

    public function recent(int $limit, DateTimeImmutable $since, DateTimeImmutable $until): array
    {
        $rows = $this->db->select(
            self::SELECT . 'WHERE o.created_at >= ? AND o.created_at <= ? ORDER BY o.id DESC LIMIT ?',
            [$since->format('Y-m-d H:i:s'), $until->format('Y-m-d H:i:s'), $limit]
        );
        return array_map($this->hydrate(...), $rows);
    }

    public function publicToken(int $orderId): ?string
    {
        $token = $this->db->scalar('SELECT public_token FROM orders WHERE id = ?', [$orderId]);
        return is_string($token) && $token !== '' ? $token : null;
    }

    public function assignPublicToken(int $orderId, string $token): void
    {
        $this->db->execute('UPDATE orders SET public_token = ? WHERE id = ? AND public_token IS NULL', [$token, $orderId]);
    }

    public function findIdByPublicToken(string $token): ?int
    {
        $id = $this->db->scalar('SELECT id FROM orders WHERE public_token = ?', [$token]);
        return $id === null || $id === false ? null : (int) $id;
    }

    public function updateStatus(int $id, OrderStatus $from, OrderStatus $to): void
    {
        $affected = $this->db->execute(
            'UPDATE orders SET status = ? WHERE id = ? AND status = ?',
            [$to->value, $id, $from->value],
        );
        if ($affected === 0) {
            throw new ConflictException();
        }
    }

    public function summary(DateTimeImmutable $since, DateTimeImmutable $until): OrderSummary
    {
        $row = $this->db->selectOne(
            "SELECT COALESCE(SUM(status = 'open'), 0) AS open_orders, COALESCE(SUM(status = 'completed'), 0) AS completed_orders, "
            . "COALESCE(SUM(CASE WHEN status = 'completed' THEN total ELSE 0 END), 0) AS completed_total "
            . 'FROM orders WHERE created_at >= ? AND created_at <= ?',
            [$since->format('Y-m-d H:i:s'), $until->format('Y-m-d H:i:s')],
        ) ?? ['open_orders' => 0, 'completed_orders' => 0, 'completed_total' => '0'];
        return new OrderSummary(
            (int) $row['open_orders'],
            (int) $row['completed_orders'],
            self::money($row['completed_total']),
        );
    }
}
