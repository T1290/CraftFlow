<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use Doctrine\DBAL\Connection;

class OrderRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Create a customer order request.
     */
    public function create(array $data): int
    {
        $this->db->executeStatement(
            "INSERT INTO orders (
                customer_id,
                created_by,
                product_name,
                quantity,
                order_description,
                design_details,
                dimensions,
                material_requirements,
                color,
                special_requests,
                order_status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
            [
                $data['customer_id'],
                $data['created_by'],
                $data['product_name'],
                $data['quantity'],
                $data['order_description'],
                $data['design_details'],
                $data['dimensions'],
                $data['material_requirements'],
                $data['color'],
                $data['special_requests'],
            ]
        );

        return (int) $this->db->lastInsertId('orders_order_id_seq');
    }

    /**
     * Retrieve orders with customer details and payment balances.
     */
    public function findAll(
        ?int $customerId = null,
        ?string $status = null,
        ?string $deliveryStatus = null
    ): array {
        $sql = "
            SELECT
                o.order_id,
                o.customer_id,
                o.created_by,
                o.product_name,
                o.quantity,
                o.order_description,
                o.design_details,
                o.dimensions,
                o.material_requirements,
                o.color,
                o.special_requests,
                o.agreed_price,
                o.expected_delivery_date,
                o.actual_delivery_date,
                o.order_status,
                o.delivery_status,
                o.created_at,
                o.updated_at,
                u.full_name AS customer_name,
                u.username AS customer_username,
                u.email AS customer_email,
                u.phone_number AS customer_phone,
                COALESCE(p.total_paid, 0.00) AS total_paid,
                CASE
                    WHEN o.agreed_price IS NULL THEN NULL
                    ELSE o.agreed_price - COALESCE(p.total_paid, 0.00)
                END AS remaining_balance,
                CASE
                    WHEN o.agreed_price IS NULL THEN 'UNPRICED'
                    WHEN COALESCE(p.total_paid, 0.00) = 0 THEN 'UNPAID'
                    WHEN COALESCE(p.total_paid, 0.00) < o.agreed_price
                        THEN 'PARTIALLY_PAID'
                    ELSE 'PAID'
                END AS payment_status
            FROM orders o
            INNER JOIN users u ON u.user_id = o.customer_id
            LEFT JOIN (
                SELECT order_id, SUM(amount) AS total_paid
                FROM payments
                GROUP BY order_id
            ) p ON p.order_id = o.order_id
            WHERE 1 = 1
        ";

        $params = [];

        if ($customerId !== null) {
            $sql .= " AND o.customer_id = ?";
            $params[] = $customerId;
        }

        if ($status !== null) {
            $sql .= " AND o.order_status = ?";
            $params[] = $status;
        }

        if ($deliveryStatus !== null) {
            $sql .= " AND o.delivery_status = ?";
            $params[] = $deliveryStatus;
        }

        $sql .= " ORDER BY o.created_at DESC";

        return $this->db->fetchAllAssociative($sql, $params);
    }

    /**
     * Retrieve one order with its customer and payment information.
     */
    public function findById(int $id): ?array
    {
        $orders = $this->db->fetchAllAssociative(
            "
            SELECT
                o.*,
                u.full_name AS customer_name,
                u.username AS customer_username,
                u.email AS customer_email,
                u.phone_number AS customer_phone,
                COALESCE(p.total_paid, 0.00) AS total_paid,
                CASE
                    WHEN o.agreed_price IS NULL THEN NULL
                    ELSE o.agreed_price - COALESCE(p.total_paid, 0.00)
                END AS remaining_balance,
                CASE
                    WHEN o.agreed_price IS NULL THEN 'UNPRICED'
                    WHEN COALESCE(p.total_paid, 0.00) = 0 THEN 'UNPAID'
                    WHEN COALESCE(p.total_paid, 0.00) < o.agreed_price
                        THEN 'PARTIALLY_PAID'
                    ELSE 'PAID'
                END AS payment_status
            FROM orders o
            INNER JOIN users u ON u.user_id = o.customer_id
            LEFT JOIN (
                SELECT order_id, SUM(amount) AS total_paid
                FROM payments
                GROUP BY order_id
            ) p ON p.order_id = o.order_id
            WHERE o.order_id = ?
            LIMIT 1
            ",
            [$id]
        );

        return $orders[0] ?? null;
    }

    /**
     * Update an order's agreed price and status.
     */
    public function updatePricingAndStatus(
        int $id,
        string $agreedPrice,
        string $status
    ): bool {
        return $this->db->executeStatement(
            "UPDATE orders
             SET agreed_price = ?, order_status = ?
             WHERE order_id = ?",
            [$agreedPrice, $status, $id]
        ) > 0;
    }

    /**
     * Update an order's delivery fields.
     */
    public function updateDelivery(
        int $id,
        string $deliveryStatus,
        ?string $expectedDeliveryDate,
        ?string $actualDeliveryDate
    ): bool {
        return $this->db->executeStatement(
            "UPDATE orders
             SET delivery_status = ?,
                 expected_delivery_date = COALESCE(?, expected_delivery_date),
                 actual_delivery_date = ?
             WHERE order_id = ?",
            [$deliveryStatus, $expectedDeliveryDate, $actualDeliveryDate, $id]
        ) > 0;
    }
}
