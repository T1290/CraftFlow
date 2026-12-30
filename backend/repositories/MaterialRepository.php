<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use Doctrine\DBAL\Connection;

class MaterialRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function findAll(array $filters = []): array
    {
        $sql = 'SELECT * FROM materials WHERE 1 = 1';
        $params = [];

        if (isset($filters['is_active'])) {
            $sql .= ' AND is_active = ?';
            $params[] = (int) (bool) $filters['is_active'];
        }
        if (!empty($filters['low_stock'])) {
            $sql .= ' AND is_active = 1 AND minimum_stock_level > 0 AND quantity_available <= minimum_stock_level';
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (material_name LIKE ? OR description LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY material_name ASC';

        return $this->db->fetchAllAssociative($sql, $params);
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT * FROM materials WHERE material_id = ?',
            [$id]
        );

        return $row ?: null;
    }

    /**
     * Row-lock a material inside a transaction for stock mutations.
     */
    public function findByIdForUpdate(int $id): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT * FROM materials WHERE material_id = ? FOR UPDATE',
            [$id]
        );

        return $row ?: null;
    }

    public function create(array $data): int
    {
        $this->db->executeStatement(
            'INSERT INTO materials
                (material_name, description, is_active, quantity_available, unit,
                 minimum_stock_level, unit_cost)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $data['material_name'],
                $data['description'] ?? null,
                $data['is_active'] ?? 1,
                $data['quantity_available'] ?? 0,
                $data['unit'],
                $data['minimum_stock_level'] ?? 0,
                $data['unit_cost'] ?? null,
            ]
        );

        return (int) $this->db->lastInsertId('materials_material_id_seq');
    }

    public function update(int $id, array $data): bool
    {
        $sets = [];
        $params = [];

        $allowed = [
            'material_name' => 'material_name',
            'description' => 'description',
            'is_active' => 'is_active',
            'unit' => 'unit',
            'minimum_stock_level' => 'minimum_stock_level',
            'unit_cost' => 'unit_cost',
        ];

        foreach ($allowed as $key => $column) {
            if (array_key_exists($key, $data)) {
                $sets[] = "{$column} = ?";
                $params[] = $data[$key];
            }
        }

        if (!$sets) {
            return false;
        }

        $params[] = $id;

        return $this->db->executeStatement(
            'UPDATE materials SET ' . implode(', ', $sets) . ' WHERE material_id = ?',
            $params
        ) > 0;
    }

    public function adjustQuantity(int $id, string $delta): bool
    {
        // $delta is a signed decimal string; CHECK constraint blocks negatives.
        return $this->db->executeStatement(
            'UPDATE materials SET quantity_available = quantity_available + ? WHERE material_id = ?',
            [$delta, $id]
        ) > 0;
    }

    public function hasTransactions(int $id): bool
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM stock_transactions WHERE material_id = ?',
            [$id]
        ) > 0;
    }

    public function delete(int $id): bool
    {
        return $this->db->executeStatement(
            'DELETE FROM materials WHERE material_id = ?',
            [$id]
        ) > 0;
    }

    public function findTransactions(array $filters = []): array
    {
        $sql = '
            SELECT
                st.transaction_id,
                st.material_id,
                m.material_name,
                st.manager_id,
                u.full_name AS manager_name,
                st.transaction_type,
                st.quantity,
                st.transaction_date,
                st.notes
            FROM stock_transactions st
            INNER JOIN materials m ON m.material_id = st.material_id
            INNER JOIN users u ON u.user_id = st.manager_id
            WHERE 1 = 1
        ';
        $params = [];

        if (!empty($filters['material_id'])) {
            $sql .= ' AND st.material_id = ?';
            $params[] = (int) $filters['material_id'];
        }
        if (!empty($filters['type'])) {
            $sql .= ' AND st.transaction_type = ?';
            $params[] = $filters['type'];
        }
        if (!empty($filters['from'])) {
            $sql .= ' AND st.transaction_date >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $sql .= ' AND st.transaction_date <= ?';
            $params[] = $filters['to'] . ' 23:59:59';
        }

        $sql .= ' ORDER BY st.transaction_date DESC, st.transaction_id DESC LIMIT 500';

        return $this->db->fetchAllAssociative($sql, $params);
    }

    public function createTransaction(array $data): int
    {
        $this->db->executeStatement(
            'INSERT INTO stock_transactions
                (material_id, manager_id, transaction_type, quantity, notes)
             VALUES (?, ?, ?, ?, ?)',
            [
                $data['material_id'],
                $data['manager_id'],
                $data['transaction_type'],
                $data['quantity'],
                $data['notes'] ?? null,
            ]
        );

        return (int) $this->db->lastInsertId('materials_material_id_seq');
    }
}
