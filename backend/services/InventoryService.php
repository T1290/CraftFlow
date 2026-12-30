<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\MaterialRepository;
use Doctrine\DBAL\Connection;

class InventoryService
{
    private MaterialRepository $repo;
    private AuditLogService $audit;
    private Connection $db;

    public function __construct()
    {
        $this->repo = new MaterialRepository();
        $this->audit = new AuditLogService();
        $this->db = Database::getConnection();
    }

    public function getMaterials(array $filters = []): array
    {
        return $this->repo->findAll($filters);
    }

    public function getMaterial(int $id): ?array
    {
        return $id > 0 ? $this->repo->findById($id) : null;
    }

    public function getTransactions(array $filters = []): array
    {
        return $this->repo->findTransactions($filters);
    }

    public function createMaterial(array $data, int $managerId): int
    {
        $material = $this->validateMaterialData($data, true);

        $this->db->beginTransaction();
        try {
            $id = $this->repo->create($material);
            $this->audit->record($managerId, 'CREATE', 'material', $id);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $id;
    }

    public function updateMaterial(int $id, array $data, int $managerId): array
    {
        $existing = $this->repo->findById($id);
        if (!$existing) {
            throw new \InvalidArgumentException('Material not found');
        }

        $update = $this->validateMaterialData($data, false);
        if (!$update) {
            throw new \InvalidArgumentException('No updatable fields provided');
        }

        $this->db->beginTransaction();
        try {
            $this->repo->update($id, $update);
            $this->audit->record($managerId, 'UPDATE', 'material', $id);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $this->repo->findById($id);
    }

    /**
     * Delete a material that has no stock history; otherwise deactivate it.
     */
    public function deleteMaterial(int $id, int $managerId): void
    {
        $existing = $this->repo->findById($id);
        if (!$existing) {
            throw new \InvalidArgumentException('Material not found');
        }

        $this->db->beginTransaction();
        try {
            if ($this->repo->hasTransactions($id)) {
                // Preserve history: deactivate instead of deleting.
                $this->repo->update($id, ['is_active' => 0]);
                $this->audit->record($managerId, 'UPDATE', 'material', $id);
            } else {
                $this->repo->delete($id);
                $this->audit->record($managerId, 'DELETE', 'material', $id);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Record a stock-in or stock-out transaction with row locking.
     * Stock-out can never drive quantity_available negative.
     */
    public function recordTransaction(array $data, int $managerId): int
    {
        $materialId = filter_var($data['material_id'] ?? null, FILTER_VALIDATE_INT);
        $type = strtoupper(trim((string) ($data['transaction_type'] ?? '')));

        if ($materialId === false || $materialId <= 0) {
            throw new \InvalidArgumentException('A valid material is required');
        }
        if (!in_array($type, ['STOCK_IN', 'STOCK_OUT'], true)) {
            throw new \InvalidArgumentException('Transaction type must be STOCK_IN or STOCK_OUT');
        }

        $quantity = $this->parseQuantity($data['quantity'] ?? null);
        if ($quantity === null || (float) $quantity <= 0) {
            throw new \InvalidArgumentException('Quantity must be a positive number');
        }

        $notes = $data['notes'] ?? null;
        if ($notes !== null) {
            $notes = trim((string) $notes);
            if ($notes === '') {
                $notes = null;
            } elseif (strlen($notes) > 2000) {
                throw new \InvalidArgumentException('Notes exceed 2000 characters');
            }
        }

        $this->db->beginTransaction();
        try {
            $material = $this->repo->findByIdForUpdate($materialId);
            if (!$material) {
                throw new \InvalidArgumentException('Material not found');
            }

            $current = (string) $material['quantity_available'];
            if ($type === 'STOCK_OUT') {
                if ((float) $current < (float) $quantity) {
                    throw new \InvalidArgumentException(
                        "Insufficient stock: {$current} {$material['unit']} available"
                    );
                }
                $this->repo->adjustQuantity($materialId, '-' . $quantity);
            } else {
                $this->repo->adjustQuantity($materialId, $quantity);
            }

            $txnId = $this->repo->createTransaction([
                'material_id' => $materialId,
                'manager_id' => $managerId,
                'transaction_type' => $type,
                'quantity' => $quantity,
                'notes' => $notes,
            ]);

            $this->audit->record($managerId, 'CREATE', 'stock_transaction', $txnId);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $txnId;
    }

    private function validateMaterialData(array $data, bool $creating): array
    {
        $out = [];

        if ($creating || array_key_exists('material_name', $data)) {
            $name = trim((string) ($data['material_name'] ?? ''));
            if ($name === '' || strlen($name) > 100) {
                throw new \InvalidArgumentException('Material name is required (max 100 characters)');
            }
            $out['material_name'] = $name;
        }

        if ($creating || array_key_exists('unit', $data)) {
            $unit = trim((string) ($data['unit'] ?? ''));
            if ($unit === '' || strlen($unit) > 30) {
                throw new \InvalidArgumentException('Unit is required (max 30 characters)');
            }
            $out['unit'] = $unit;
        }

        if (array_key_exists('description', $data)) {
            $desc = $data['description'];
            if ($desc !== null) {
                $desc = trim((string) $desc);
                if ($desc === '') {
                    $desc = null;
                } elseif (strlen($desc) > 2000) {
                    throw new \InvalidArgumentException('Description exceeds 2000 characters');
                }
            }
            $out['description'] = $desc;
        }

        if (array_key_exists('is_active', $data)) {
            $out['is_active'] = filter_var($data['is_active'], FILTER_VALIDATE_BOOL) ? 1 : 0;
        }

        foreach (['minimum_stock_level', 'unit_cost'] as $field) {
            if (array_key_exists($field, $data)) {
                $out[$field] = $this->parseQuantity($data[$field], true);
            }
        }

        if ($creating) {
            $out['is_active'] = array_key_exists('is_active', $out) ? $out['is_active'] : 1;
            $out['minimum_stock_level'] = $out['minimum_stock_level'] ?? '0.00';
            if (array_key_exists('quantity_available', $data)) {
                $qty = $this->parseQuantity($data['quantity_available']);
                if ($qty === null || (float) $qty < 0) {
                    throw new \InvalidArgumentException('Initial quantity cannot be negative');
                }
                $out['quantity_available'] = $qty;
            } else {
                $out['quantity_available'] = '0.00';
            }
        }

        return $out;
    }

    /**
     * Normalize a decimal input to a plain decimal string; null when empty/nullable.
     */
    private function parseQuantity(mixed $value, bool $nullable = false): ?string
    {
        if ($value === null || $value === '') {
            if ($nullable) {
                return null;
            }
            return null;
        }
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Invalid numeric value');
        }
        $v = trim($value);
        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $v)) {
            throw new \InvalidArgumentException('Quantity must be a non-negative number with at most 2 decimals');
        }
        return $v;
    }
}
