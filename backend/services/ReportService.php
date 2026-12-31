<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Doctrine\DBAL\Connection;

class ReportService
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Aggregate workshop metrics for a date range (YYYY-MM-DD, inclusive).
     * Revenue counts only money actually recorded in `payments`
     * (direct records + approved customer submissions) — never order prices.
     */
    public function summary(?string $from = null, ?string $to = null): array
    {
        $from = $this->validDate($from) ?? '1970-01-01';
        $to = $this->validDate($to) ?? '2999-12-31';

        return [
            'range' => ['from' => $from, 'to' => $to],
            'orders' => $this->orderStats($from, $to),
            'revenue' => $this->revenueStats($from, $to),
            'tasks' => $this->taskStats($from, $to),
            'inventory' => $this->inventoryStats($from, $to),
            'deliveries' => $this->deliveryStats(),
            'appointments' => $this->appointmentStats($from, $to),
        ];
    }

    private function orderStats(string $from, string $to): array
    {
        $byStatus = $this->db->fetchAllKeyValue(
            'SELECT order_status, COUNT(*) FROM orders GROUP BY order_status'
        );

        $endExclusive = (new \DateTime($to))->modify('+1 day')->format('Y-m-d');

        $inRange = $this->db->fetchAssociative(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(agreed_price), 0) AS priced_total
             FROM orders
             WHERE created_at >= ? AND created_at < ?',
            [$from, $endExclusive]
        );

        $outstanding = $this->db->fetchAssociative(
            "SELECT COALESCE(SUM(o.agreed_price - COALESCE(p.total_paid, 0)), 0) AS outstanding
             FROM orders o
             LEFT JOIN (SELECT order_id, SUM(amount) AS total_paid FROM payments GROUP BY order_id) p
               ON p.order_id = o.order_id
             WHERE o.agreed_price IS NOT NULL AND o.order_status != 'cancelled'"
        );

        return [
            'by_status' => array_map('intval', $byStatus),
            'created_in_range' => (int) ($inRange['cnt'] ?? 0),
            'priced_total_in_range' => (float) ($inRange['priced_total'] ?? 0),
            'outstanding_balance' => (float) ($outstanding['outstanding'] ?? 0),
        ];
    }

    private function revenueStats(string $from, string $to): array
    {
        // payments = money actually received (manager records + approved submissions).
        $endExclusive = (new \DateTime($to))->modify('+1 day')->format('Y-m-d');

        $rows = $this->db->fetchAllAssociative(
            "SELECT payment_type, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total
             FROM payments
             WHERE payment_date >= ? AND payment_date < ?
             GROUP BY payment_type",
            [$from, $endExclusive]
        );

        $byType = [];
        $total = 0.0;
        foreach ($rows as $r) {
            $byType[$r['payment_type']] = [
                'count' => (int) $r['cnt'],
                'total' => (float) $r['total'],
            ];
            $total += (float) $r['total'];
        }

        $pending = $this->db->fetchAssociative(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total
             FROM payment_submissions WHERE status = 'PENDING'"
        );

        return [
            'received_in_range' => $total,
            'by_type' => $byType,
            'pending_submissions' => (int) ($pending['cnt'] ?? 0),
            'pending_submissions_amount' => (float) ($pending['total'] ?? 0),
        ];
    }

    private function taskStats(string $from, string $to): array
    {
        $byStatus = $this->db->fetchAllKeyValue(
            'SELECT task_status, COUNT(*) FROM production_tasks GROUP BY task_status'
        );

        $completed = $this->db->fetchAssociative(
            'SELECT COUNT(*) AS cnt FROM production_tasks
             WHERE task_status = "completed" AND completion_date >= ? AND completion_date <= ?',
            [$from, $to]
        );

        return [
            'by_status' => array_map('intval', $byStatus),
            'completed_in_range' => (int) ($completed['cnt'] ?? 0),
        ];
    }

    private function inventoryStats(string $from, string $to): array
    {
        $totals = $this->db->fetchAssociative(
            'SELECT COUNT(*) AS materials,
                    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_materials,
                    SUM(CASE WHEN is_active = 1 AND minimum_stock_level > 0
                              AND quantity_available <= minimum_stock_level THEN 1 ELSE 0 END) AS low_stock
             FROM materials'
        );

        $endExclusive = (new \DateTime($to))->modify('+1 day')->format('Y-m-d');

        $movement = $this->db->fetchAssociative(
            "SELECT
                COALESCE(SUM(CASE WHEN transaction_type = 'STOCK_IN' THEN quantity ELSE 0 END), 0) AS stock_in,
                COALESCE(SUM(CASE WHEN transaction_type = 'STOCK_OUT' THEN quantity ELSE 0 END), 0) AS stock_out,
                COUNT(*) AS transactions
             FROM stock_transactions
             WHERE transaction_date >= ? AND transaction_date < ?",
            [$from, $endExclusive]
        );

        return [
            'materials_total' => (int) ($totals['materials'] ?? 0),
            'materials_active' => (int) ($totals['active_materials'] ?? 0),
            'low_stock_count' => (int) ($totals['low_stock'] ?? 0),
            'stock_in_in_range' => (float) ($movement['stock_in'] ?? 0),
            'stock_out_in_range' => (float) ($movement['stock_out'] ?? 0),
            'transactions_in_range' => (int) ($movement['transactions'] ?? 0),
        ];
    }

    private function deliveryStats(): array
    {
        $rows = $this->db->fetchAllKeyValue(
            'SELECT delivery_status, COUNT(*) FROM orders GROUP BY delivery_status'
        );

        return ['by_status' => array_map('intval', $rows)];
    }

    private function appointmentStats(string $from, string $to): array
    {
        $rows = $this->db->fetchAllKeyValue(
            'SELECT status, COUNT(*) FROM appointments
             WHERE appointment_date >= ? AND appointment_date <= ?
             GROUP BY status',
            [$from, $to]
        );

        return ['by_status' => array_map('intval', $rows)];
    }

    private function validDate(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = trim($value);
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : null;
    }
}
