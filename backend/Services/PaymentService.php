<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\OrderRepository;
use App\Repositories\PaymentRepository;
use App\Services\AuditLogService;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class PaymentService
{
    private Connection $db;
    private PaymentRepository $paymentRepo;
    private AuditLogService $auditLog;
    private OrderRepository $orderRepo;

    private const ALLOWED_METHODS = [
        'CASH',
        'BANK_TRANSFER',
        'TELEBIRR',
        'OTHER',
    ];

    private const ALLOWED_TYPES = [
        'DEPOSIT',
        'PARTIAL',
        'FINAL',
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->paymentRepo = new PaymentRepository();
        $this->orderRepo = new OrderRepository();
        $this->auditLog = new AuditLogService();
    }

    /**
     * Submit a customer payment for manager verification.
     */
    public function submit(array $data, int $customerId): int
    {
        $orderId = filter_var(
            $data['order_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $amount = trim((string) ($data['amount'] ?? ''));
        $method = strtoupper(trim(
            (string) ($data['payment_method'] ?? '')
        ));
        $type = strtoupper(trim(
            (string) ($data['payment_type'] ?? '')
        ));

        $reference = trim(
            (string) ($data['transaction_reference'] ?? '')
        );

        if ($orderId === false || $orderId <= 0) {
            throw new InvalidArgumentException('Invalid order ID');
        }

        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount)) {
            throw new InvalidArgumentException(
                'Enter a valid payment amount'
            );
        }

        $amountParts = explode('.', $amount, 2);

        $amountCents =
            ((int) $amountParts[0] * 100) +
            (int) str_pad($amountParts[1] ?? '', 2, '0');

        if ($amountCents <= 0) {
            throw new InvalidArgumentException(
                'Payment amount must be greater than zero'
            );
        }

        if (!in_array($method, self::ALLOWED_METHODS, true)) {
            throw new InvalidArgumentException(
                'Invalid payment method'
            );
        }

        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            throw new InvalidArgumentException(
                'Invalid payment type'
            );
        }

        if (strlen($reference) > 120) {
            throw new InvalidArgumentException(
                'Transaction reference is too long'
            );
        }

        if ($reference === '') {
            $reference = null;
        }

        $this->db->beginTransaction();

        try {
            $order = $this->paymentRepo
                ->findOrderForPaymentUpdate($orderId);

            if (!$order) {
                throw new InvalidArgumentException(
                    'Order not found'
                );
            }

            if ((int) $order['customer_id'] !== $customerId) {
                throw new InvalidArgumentException(
                    'You cannot submit payment for this order'
                );
            }

            if ($order['agreed_price'] === null) {
                throw new InvalidArgumentException(
                    'The order must be priced before payment'
                );
            }

            if (in_array(
                $order['order_status'],
                ['cancelled'],
                true
            )) {
                throw new InvalidArgumentException(
                    'Payment cannot be submitted for a cancelled order'
                );
            }

            $summary = $this->paymentRepo
                ->getOrderPaymentSummary($orderId);

            $price = (string) $summary['agreed_price'];
            $paid = (string) $summary['total_paid'];

            $priceParts = explode('.', $price, 2);
            $paidParts = explode('.', $paid, 2);

            $priceCents =
                ((int) $priceParts[0] * 100) +
                (int) str_pad($priceParts[1] ?? '', 2, '0');

            $paidCents =
                ((int) $paidParts[0] * 100) +
                (int) str_pad($paidParts[1] ?? '', 2, '0');

            $remainingCents = $priceCents - $paidCents;

            if ($amountCents > $remainingCents) {
                throw new InvalidArgumentException(
                    'Payment exceeds the outstanding balance'
                );
            }

            $submissionId = $this->paymentRepo->createSubmission([
                'order_id' => $orderId,
                'customer_id' => $customerId,
                'amount' => number_format(
                    intdiv($amountCents, 100),
                    0,
                    '.',
                    ''
                ) . '.' . str_pad(
                    (string) ($amountCents % 100),
                    2,
                    '0',
                    STR_PAD_LEFT
                ),
                'payment_method' => $method,
                'transaction_reference' => $reference,
                'payment_type' => $type,
            ]);

            $this->auditLog->record(
    $customerId,
    'PAYMENT_SUBMIT',
    'payment_submission',
    $submissionId
);

            $this->db->commit();

            return $submissionId;

        } catch (Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }


    /**
     * Approve a customer payment submission.
     * Creates exactly one verified ledger entry.
     */
    public function approve(
        int $submissionId,
        int $managerId,
        ?string $reviewNotes = null
    ): int {
        if ($submissionId <= 0 || $managerId <= 0) {
            throw new InvalidArgumentException(
                'Invalid submission or manager ID'
            );
        }

        $this->db->beginTransaction();

        try {
            $submission = $this->paymentRepo
                ->findSubmissionForUpdate($submissionId);

            if (!$submission) {
                throw new InvalidArgumentException(
                    'Payment submission not found'
                );
            }

if ($submission['status'] !== 'PENDING') {
    throw new InvalidArgumentException(
        'This payment submission has already been reviewed'
    );
}

            $orderId = (int) $submission['order_id'];

            $order = $this->paymentRepo
                ->findOrderForPaymentUpdate($orderId);

            if (!$order) {
                throw new InvalidArgumentException(
                    'Order not found'
                );
            }

            if ($order['agreed_price'] === null) {
                throw new InvalidArgumentException(
                    'The order has no agreed price'
                );
            }

            if ($order['order_status'] === 'cancelled') {
                throw new InvalidArgumentException(
                    'Cannot approve payment for a cancelled order'
                );
            }

            $summary = $this->paymentRepo
                ->getOrderPaymentSummary($orderId);

            $priceParts = explode(
                '.',
                (string) $summary['agreed_price'],
                2
            );

            $paidParts = explode(
                '.',
                (string) $summary['total_paid'],
                2
            );

            $priceCents =
                ((int) $priceParts[0] * 100) +
                (int) str_pad($priceParts[1] ?? '', 2, '0');

            $paidCents =
                ((int) $paidParts[0] * 100) +
                (int) str_pad($paidParts[1] ?? '', 2, '0');

            $amountParts = explode(
                '.',
                (string) $submission['amount'],
                2
            );

            $amountCents =
                ((int) $amountParts[0] * 100) +
                (int) str_pad($amountParts[1] ?? '', 2, '0');

            if (
                $amountCents <= 0 ||
                $amountCents > ($priceCents - $paidCents)
            ) {
                throw new InvalidArgumentException(
                    'Payment exceeds the outstanding balance'
                );
            }

            $paymentId = $this->paymentRepo->createPayment([
                'order_id' => $orderId,
                'amount' => $submission['amount'],
                'payment_method' => $submission['payment_method'],
                'payment_type' => $submission['payment_type'],
                'recorded_by' => $managerId,
                'notes' => $reviewNotes,
            ]);

            $updated = $this->paymentRepo->updateSubmissionReview(
                $submissionId,
                'APPROVED',
                $managerId,
                $reviewNotes,
                $paymentId
            );

            if (!$updated) {
                throw new RuntimeException(
                    'Unable to update payment submission'
                );
            }

            $this->auditLog->record(
    $managerId,
    'PAYMENT_APPROVE',
    'payment_submission',
    $submissionId
);
            $this->db->commit();

            $customerId = (int) ($submission['customer_id'] ?? $order['customer_id'] ?? 0);
            if ($customerId > 0) {
                try {
                    (new NotificationService())->create(
                        $customerId,
                        'Payment approved',
                        'Your payment submission for order #' . $orderId . ' was approved.',
                        'payment',
                        $orderId
                    );
                } catch (Throwable $e) {
                    error_log('Notification dispatch failed: ' . $e->getMessage());
                }
            }

            return $paymentId;

        } catch (Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Reject a customer payment submission.
     */
    public function reject(
        int $submissionId,
        int $managerId,
        string $reviewNotes
    ): bool {
        $reviewNotes = trim($reviewNotes);

        if ($reviewNotes === '') {
            throw new InvalidArgumentException(
                'A rejection reason is required'
            );
        }

        if (strlen($reviewNotes) > 5000) {
            throw new InvalidArgumentException(
                'Rejection reason is too long'
            );
        }

        $this->db->beginTransaction();

        try {
            $submission = $this->paymentRepo
                ->findSubmissionForUpdate($submissionId);

            if (!$submission) {
                throw new InvalidArgumentException(
                    'Payment submission not found'
                );
            }

            if ($submission['status'] !== 'PENDING') {
                throw new InvalidArgumentException(
                    'This payment submission has already been reviewed'
                );
            }

            $updated = $this->paymentRepo->updateSubmissionReview(
                $submissionId,
                'REJECTED',
                $managerId,
                $reviewNotes
            );

            if (!$updated) {
                throw new RuntimeException(
                    'Unable to reject payment submission'
                );
            }

            $this->auditLog->record(
    $managerId,
    'PAYMENT_REJECT',
    'payment_submission',
    $submissionId
);
            $this->db->commit();

            $customerId = (int) ($submission['customer_id'] ?? 0);
            if ($customerId > 0) {
                try {
                    (new NotificationService())->create(
                        $customerId,
                        'Payment rejected',
                        'Your payment submission was rejected: ' . $reviewNotes,
                        'payment',
                        (int) $submission['order_id']
                    );
                } catch (Throwable $e) {
                    error_log('Notification dispatch failed: ' . $e->getMessage());
                }
            }

            return true;

        } catch (Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }
/**
 * Record a payment received directly by the workshop.
 */
public function recordDirect(
    int $orderId,
    int $managerId,
    string $amount,
    string $method,
    string $type,
    ?string $notes = null
): int {
    if ($orderId <= 0 || $managerId <= 0) {
        throw new InvalidArgumentException(
            'Invalid order or manager ID'
        );
    }

    $amount = trim($amount);
    $method = strtoupper(trim($method));
    $type = strtoupper(trim($type));
    $notes = $notes !== null ? trim($notes) : null;

    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount)) {
        throw new InvalidArgumentException(
            'Enter a valid payment amount'
        );
    }

    $amountParts = explode('.', $amount, 2);

    $amountCents =
        ((int) $amountParts[0] * 100) +
        (int) str_pad($amountParts[1] ?? '', 2, '0');

    if ($amountCents <= 0) {
        throw new InvalidArgumentException(
            'Payment amount must be greater than zero'
        );
    }

    if (!in_array($method, self::ALLOWED_METHODS, true)) {
        throw new InvalidArgumentException(
            'Invalid payment method'
        );
    }

    if (!in_array($type, self::ALLOWED_TYPES, true)) {
        throw new InvalidArgumentException(
            'Invalid payment type'
        );
    }

    if ($notes !== null && strlen($notes) > 5000) {
        throw new InvalidArgumentException(
            'Payment notes are too long'
        );
    }

    $normalizedAmount = number_format(
        intdiv($amountCents, 100),
        0,
        '.',
        ''
    ) . '.' . str_pad(
        (string) ($amountCents % 100),
        2,
        '0',
        STR_PAD_LEFT
    );

    $this->db->beginTransaction();

    try {
        $order = $this->paymentRepo
            ->findOrderForPaymentUpdate($orderId);

        if (!$order) {
            throw new InvalidArgumentException(
                'Order not found'
            );
        }

        if ($order['agreed_price'] === null) {
            throw new InvalidArgumentException(
                'The order must be priced before payment'
            );
        }

        if ($order['order_status'] === 'cancelled') {
            throw new InvalidArgumentException(
                'Cannot record payment for a cancelled order'
            );
        }

        $summary = $this->paymentRepo
            ->getOrderPaymentSummary($orderId);

        $priceParts = explode(
            '.',
            (string) $summary['agreed_price'],
            2
        );

        $paidParts = explode(
            '.',
            (string) $summary['total_paid'],
            2
        );

        $priceCents =
            ((int) $priceParts[0] * 100) +
            (int) str_pad($priceParts[1] ?? '', 2, '0');

        $paidCents =
            ((int) $paidParts[0] * 100) +
            (int) str_pad($paidParts[1] ?? '', 2, '0');

        if ($amountCents > ($priceCents - $paidCents)) {
            throw new InvalidArgumentException(
                'Payment exceeds the outstanding balance'
            );
        }

        $paymentId = $this->paymentRepo->createPayment([
            'order_id' => $orderId,
            'amount' => $normalizedAmount,
            'payment_method' => $method,
            'payment_type' => $type,
            'recorded_by' => $managerId,
            'notes' => $notes,
        ]);

        $this->auditLog->record(
            $managerId,
            'PAYMENT_RECORD',
            'payment',
            $paymentId
        );

        $this->db->commit();

        return $paymentId;

    } catch (Throwable $e) {
        if ($this->db->isTransactionActive()) {
            $this->db->rollBack();
        }

        throw $e;
    }
}
    /**
     * Retrieve payment submissions.
     */
    public function getSubmissions(
        ?int $customerId = null,
        ?string $status = null
    ): array {
        if (
            $status !== null &&
            !in_array($status, ['PENDING', 'APPROVED', 'REJECTED'], true)
        ) {
            throw new InvalidArgumentException(
                'Invalid payment submission status'
            );
        }

        return $this->paymentRepo->findSubmissions(
            $customerId,
            $status
        );
    }

    /**
     * Retrieve one payment submission.
     */
public function getSubmissionById(int $id): ?array
{
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Invalid submission ID'
            );
        }

        return $this->paymentRepo->findSubmissionById($id);
    }

}
