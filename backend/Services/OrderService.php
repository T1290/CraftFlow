<?php

declare(strict_types=1);

namespace App\Services;
use App\Repositories\OrderRepository;

class OrderService
{
    private OrderRepository $orderRepo;
    private AuditLogService $audit;
    private NotificationService $notifications;

    private const ALLOWED_STATUSES = [
        'pending',
        'confirmed',
        'in_progress',
        'completed',
        'cancelled',
    ];

    private const DELIVERY_STATUSES = ['pending', 'scheduled', 'delivered', 'cancelled'];

    // delivery_status => allowed next statuses
    private const DELIVERY_TRANSITIONS = [
        'pending' => ['scheduled', 'cancelled'],
        'scheduled' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => ['scheduled'],
    ];

public function __construct()
{
    $this->orderRepo = new OrderRepository();
    $this->audit = new AuditLogService();
    $this->notifications = new NotificationService();
}

    public function getAll(
        ?int $customerId = null,
        ?string $status = null,
        ?string $deliveryStatus = null
    ): array {
        return $this->orderRepo->findAll($customerId, $status, $deliveryStatus);
    }

    public function getById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->orderRepo->findById($id);
    }

    public function create(array $data): int
    {
        $productName = trim((string) ($data['product_name'] ?? ''));
        $quantity = filter_var(
            $data['quantity'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($productName === '' || strlen($productName) > 100) {
            throw new \InvalidArgumentException(
                'Product name is required and must not exceed 100 characters'
            );
        }

        if ($quantity === false || $quantity <= 0) {
            throw new \InvalidArgumentException(
                'Quantity must be a positive whole number'
            );
        }

        if (empty($data['customer_id'])) {
            throw new \InvalidArgumentException(
                'Customer information is required'
            );
        }

        $data['product_name'] = $productName;
        $data['quantity'] = $quantity;

        foreach ([
            'order_description',
            'design_details',
            'dimensions',
            'material_requirements',
            'color',
            'special_requests',
        ] as $field) {
            $value = $data[$field] ?? null;

            $data[$field] = $value !== null && trim((string) $value) !== ''
                ? trim((string) $value)
                : null;
        }

        return $this->orderRepo->create($data);
    }

public function updatePricingAndStatus(
    int $id,
    string $agreedPrice,
    string $status
): array {
    $order = $this->getById($id);

    if (!$order) {
        throw new \InvalidArgumentException('Order not found');
    }

    if (
        !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $agreedPrice)
    ) {
        throw new \InvalidArgumentException(
            'Agreed price must be a valid amount with at most two decimal places'
        );
    }

    if (!in_array($status, self::ALLOWED_STATUSES, true)) {
        throw new \InvalidArgumentException('Invalid order status');
    }

    // Convert the agreed price into integer cents.
    $priceParts = explode('.', $agreedPrice, 2);

    $priceCents =
        ((int) $priceParts[0] * 100) +
        (int) str_pad($priceParts[1] ?? '', 2, '0');

    if ($priceCents <= 0) {
        throw new \InvalidArgumentException(
            'Agreed price must be greater than zero'
        );
    }

    // Convert verified payments into integer cents.
    $paidAmount = (string) ($order['total_paid'] ?? '0.00');

    if (!preg_match('/^\d+(\.\d{1,2})?$/', $paidAmount)) {
        throw new \RuntimeException('Invalid payment total');
    }

    $paidParts = explode('.', $paidAmount, 2);

    $paidCents =
        ((int) $paidParts[0] * 100) +
        (int) str_pad($paidParts[1] ?? '', 2, '0');

    if ($paidCents > $priceCents) {
        throw new \InvalidArgumentException(
            'Agreed price cannot be lower than payments already received'
        );
    }

    $normalizedPrice = number_format(
        intdiv($priceCents, 100),
        0,
        '.',
        ''
    ) . '.' . str_pad(
        (string) ($priceCents % 100),
        2,
        '0',
        STR_PAD_LEFT
    );

    $this->orderRepo->updatePricingAndStatus(
        $id,
        $normalizedPrice,
        $status
    );

    $customerId = isset($order['customer_id']) ? (int) $order['customer_id'] : null;
    if ($customerId) {
        $this->notifications->notify(
            $customerId,
            'Order updated',
            "Your order #{$id} was priced at {$normalizedPrice} ETB and its status is now '{$status}'.",
            'order_update'
        );
    }

    return $this->getById($id);
}

    /**
     * Manager: update delivery status and dates for an order.
     */
    public function updateDelivery(int $id, array $data, int $managerId): array
    {
        $order = $this->orderRepo->findById($id);
        if (!$order) {
            throw new \InvalidArgumentException('Order not found');
        }

        $newStatus = strtolower(trim((string) ($data['delivery_status'] ?? '')));
        if (!in_array($newStatus, self::DELIVERY_STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid delivery status');
        }

        $current = (string) ($order['delivery_status'] ?? 'pending');
        if ($newStatus !== $current && !in_array($newStatus, self::DELIVERY_TRANSITIONS[$current] ?? [], true)) {
            throw new \InvalidArgumentException("Cannot move delivery from '{$current}' to '{$newStatus}'");
        }

        $expected = $this->nullableDate($data['expected_delivery_date'] ?? null);
        $actual = null;
        if ($newStatus === 'delivered') {
            $actual = $this->nullableDate($data['actual_delivery_date'] ?? null) ?? date('Y-m-d');
        }

        $this->orderRepo->updateDelivery($id, $newStatus, $expected, $actual);
        $this->audit->record($managerId, 'UPDATE', 'delivery', $id);

        $customerId = isset($order['customer_id']) ? (int) $order['customer_id'] : null;
        if ($customerId) {
            $label = ucfirst(str_replace('_', ' ', $newStatus));
            $this->notifications->notify(
                $customerId,
                'Delivery update',
                "Delivery for your order #{$id} ({$order['product_name']}): {$label}.",
                'delivery_update'
            );
        }

        return $this->getById($id);
    }

    private function nullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = trim((string) $value);
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) {
            throw new \InvalidArgumentException('Invalid date (expected YYYY-MM-DD)');
        }
        return $v;
    }
}
