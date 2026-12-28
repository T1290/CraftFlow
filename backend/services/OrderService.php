<?php

declare(strict_types=1);

namespace App\Services;
use App\Repositories\OrderRepository;

class OrderService
{
    private OrderRepository $orderRepo;

    private const ALLOWED_STATUSES = [
        'pending',
        'confirmed',
        'in_progress',
        'completed',
        'cancelled',
    ];

public function __construct()
{
    $this->orderRepo = new OrderRepository();
}

    public function getAll(
        ?int $customerId = null,
        ?string $status = null
    ): array {
        return $this->orderRepo->findAll($customerId, $status);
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

    return $this->getById($id);
}
}
