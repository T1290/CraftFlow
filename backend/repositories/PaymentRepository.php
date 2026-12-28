<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use Doctrine\DBAL\Connection;

class PaymentRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Create a customer payment submission.
     */
public function createSubmission(array $data): int
{
        $this->db->executeStatement(
            "INSERT INTO payment_submissions (
                order_id,
                customer_id,
                amount,
                payment_method,
                transaction_reference,
                payment_type
            ) VALUES (?, ?, ?, ?, ?, ?)",
            [
                $data['order_id'],
                $data['customer_id'],
                $data['amount'],
                $data['payment_method'],
                $data['transaction_reference'],
                $data['payment_type'],
            ]
        );

        return (int) $this->db->lastInsertId(
            'payment_submissions'
        );
    }

    /**
     * Retrieve payment submissions.
     *
     * Customers see only their own submissions.
     * Managers can retrieve all submissions.
     */
    public function findSubmissions(
        ?int $customerId = null,
        ?string $status = null
    ): array {
        $sql = "
            SELECT
                ps.*,
                o.product_name,
                o.agreed_price,
                u.full_name AS customer_name,
                p.payment_date AS verified_payment_date
            FROM payment_submissions ps
            INNER JOIN orders o
                ON o.order_id = ps.order_id
            INNER JOIN users u
                ON u.user_id = ps.customer_id
            LEFT JOIN payments p
                ON p.payment_id = ps.payment_id
            WHERE 1 = 1
        ";

        $params = [];

        if ($customerId !== null) {
            $sql .= " AND ps.customer_id = ?";
            $params[] = $customerId;
        }

        if ($status !== null) {
            $sql .= " AND ps.status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY ps.submitted_at DESC";

        return $this->db->fetchAllAssociative($sql, $params);
    }

    /**
     * Retrieve one payment submission.
     */
    public function findSubmissionById(int $id): ?array
    {
        $submission = $this->db->fetchAssociative(
            "
            SELECT
                ps.*,
                o.product_name,
                o.agreed_price,
                u.full_name AS customer_name
            FROM payment_submissions ps
            INNER JOIN orders o
                ON o.order_id = ps.order_id
            INNER JOIN users u
                ON u.user_id = ps.customer_id
            WHERE ps.submission_id = ?
            LIMIT 1
            ",
            [$id]
        );

        return $submission ?: null;
    }

    /**
     * Lock a submission during approval or rejection.
     * Must be called inside a database transaction.
     */
    public function findSubmissionForUpdate(int $id): ?array
    {
        $submission = $this->db->fetchAssociative(
            "
            SELECT *
            FROM payment_submissions
            WHERE submission_id = ?
            FOR UPDATE
            ",
            [$id]
        );

        return $submission ?: null;
    }

    /**
     * Record a verified payment in the payment ledger.
     */
    public function createPayment(array $data): int
    {
        $this->db->executeStatement(
            "INSERT INTO payments (
                order_id,
                amount,
                payment_method,
                payment_type,
                recorded_by,
                notes
            ) VALUES (?, ?, ?, ?, ?, ?)",
            [
                $data['order_id'],
                $data['amount'],
                $data['payment_method'],
                $data['payment_type'],
                $data['recorded_by'],
                $data['notes'],
            ]
        );

        return (int) $this->db->lastInsertId('payments');
    }

    /**
     * Update a submission after manager review.
     */
    public function updateSubmissionReview(
        int $id,
        string $status,
        int $reviewedBy,
        ?string $reviewNotes,
        ?int $paymentId = null
    ): bool {
        return $this->db->executeStatement(
            "UPDATE payment_submissions
             SET status = ?,
                 reviewed_by = ?,
                 reviewed_at = CURRENT_TIMESTAMP,
                 review_notes = ?,
                 payment_id = ?
             WHERE submission_id = ?",
            [
                $status,
                $reviewedBy,
                $reviewNotes,
                $paymentId,
                $id,
            ]
        ) > 0;
    }

    /**
     * Calculate verified payments for an order.
     */
    public function getOrderPaymentSummary(int $orderId): array
    {
        $summary = $this->db->fetchAssociative(
            "
            SELECT
                o.agreed_price,
                COALESCE(SUM(p.amount), 0.00) AS total_paid
            FROM orders o
            LEFT JOIN payments p
                ON p.order_id = o.order_id
            WHERE o.order_id = ?
            GROUP BY o.order_id, o.agreed_price
            ",
            [$orderId]
        );

        return $summary ?: [
            'agreed_price' => null,
            'total_paid' => '0.00',
        ];
    }

    /**
     * Lock an order while processing a payment.
     * Must be called inside a database transaction.
     */
    public function findOrderForPaymentUpdate(int $orderId): ?array
    {
        $order = $this->db->fetchAssociative(
            "
            SELECT
                order_id,
                customer_id,
                agreed_price,
                order_status,
                delivery_status
            FROM orders
            WHERE order_id = ?
            FOR UPDATE
            ",
            [$orderId]
        );

        return $order ?: null;
    }
}