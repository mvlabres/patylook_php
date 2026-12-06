<?php

declare(strict_types=1);

namespace Patylook\Repositories\Mysql;

use DateTimeImmutable;
use Patylook\Contracts\OrderInstallmentRepositoryInterface;
use Patylook\Dto\InstallmentFilter;
use Patylook\Dto\ListResult;
use Patylook\Exceptions\NotFoundException;
use Patylook\Models\InstallmentStatus;
use Patylook\Models\OrderInstallment;
use Patylook\Models\OrderStatus;

final class MysqlOrderInstallmentRepository extends MysqlRepository implements OrderInstallmentRepositoryInterface
{
    private const FROM = 'FROM order_installment oi JOIN orders o ON o.id = oi.order_id JOIN customer c ON c.id = o.customer_id ';

    private const SELECT = 'SELECT oi.id, oi.order_id, oi.installment_number, oi.due_date, oi.amount, oi.status, oi.pay_date, oi.created_at, '
        . 'o.customer_id, o.status AS order_status, c.name AS customer_name, '
        . '(SELECT COUNT(*) FROM order_installment x WHERE x.order_id = oi.order_id) AS installment_count '
        . self::FROM;

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): OrderInstallment
    {
        return new OrderInstallment(
            id: (int) $row['id'],
            orderId: (int) $row['order_id'],
            installmentNumber: (int) $row['installment_number'],
            dueDate: $this->date($row['due_date']) ?? new DateTimeImmutable(),
            amount: self::money($row['amount']),
            createdAt: $this->timestamp($row['created_at']),
            status: InstallmentStatus::from((string) $row['status']),
            payDate: $this->date($row['pay_date']),
            customerId: (int) $row['customer_id'],
            customerName: (string) $row['customer_name'],
            installmentCount: (int) $row['installment_count'],
            orderStatus: OrderStatus::from((string) $row['order_status']),
        );
    }

    public function list(InstallmentFilter $filter): ListResult
    {
        $conditions = [];
        $args = [];
        if ($filter->orderId !== null) {
            $conditions[] = 'oi.order_id = ?';
            $args[] = $filter->orderId;
        }
        if ($filter->customer !== '') {
            $conditions[] = 'c.name LIKE ?';
            $args[] = self::likePattern($filter->customer);
        }
        if ($filter->status !== null) {
            $conditions[] = 'oi.status = ?';
            $args[] = $filter->status->value;
        }
        if ($filter->startDate !== null) {
            $conditions[] = 'oi.due_date >= ?';
            $args[] = self::dateParam($filter->startDate);
        }
        if ($filter->endDate !== null) {
            $conditions[] = 'oi.due_date <= ?';
            $args[] = self::dateParam($filter->endDate);
        }
        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions) . ' ';

        $total = (int) $this->db->scalar('SELECT COUNT(*) ' . self::FROM . $where, $args);
        $rows = $this->db->select(
            self::SELECT . $where . 'ORDER BY oi.due_date ASC, oi.order_id ASC, oi.installment_number ASC LIMIT ? OFFSET ?',
            [...$args, $filter->params->limit, $filter->params->offset],
        );
        return new ListResult(array_map($this->hydrate(...), $rows), $total);
    }

    public function findById(int $id): OrderInstallment
    {
        $row = $this->db->selectOne(self::SELECT . 'WHERE oi.id = ?', [$id]);
        if ($row === null) {
            throw new NotFoundException();
        }
        return $this->hydrate($row);
    }

    public function updateStatus(int $id, InstallmentStatus $status, ?DateTimeImmutable $payDate): void
    {
        $this->db->execute(
            'UPDATE order_installment SET status = ?, pay_date = ? WHERE id = ?',
            [$status->value, $payDate === null ? null : self::dateParam($payDate), $id],
        );
    }

    public function markOverdue(DateTimeImmutable $today): int
    {
        return $this->db->execute(
            "UPDATE order_installment oi JOIN orders o ON o.id = oi.order_id SET oi.status = 'overdue' "
            . "WHERE oi.status = 'open' AND oi.pay_date IS NULL AND oi.due_date < ? AND o.status <> 'canceled'",
            [self::dateParam($today)],
        );
    }
}
