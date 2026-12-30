<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use Doctrine\DBAL\Connection;

class TaskRepository
{
    private Connection $db;

    private const SELECT = '
        SELECT
            t.task_id,
            t.order_id,
            t.worker_id,
            t.task_description,
            t.production_instructions,
            t.start_date,
            t.due_date,
            t.task_status,
            t.priority,
            t.progress_percentage,
            t.problem_report,
            t.completion_date,
            t.created_at,
            t.updated_at,
            o.product_name AS order_product,
            o.order_status,
            o.customer_id,
            cu.full_name AS customer_name,
            w.full_name AS worker_name,
            w.username AS worker_username,
            w.account_status AS worker_account_status
        FROM production_tasks t
        INNER JOIN orders o ON o.order_id = t.order_id
        INNER JOIN users cu ON cu.user_id = o.customer_id
        INNER JOIN users w ON w.user_id = t.worker_id
    ';

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function findAll(array $filters = []): array
    {
        $sql = self::SELECT . ' WHERE 1 = 1';
        $params = [];

        if (!empty($filters['worker_id'])) {
            $sql .= ' AND t.worker_id = ?';
            $params[] = (int) $filters['worker_id'];
        }
        if (!empty($filters['order_id'])) {
            $sql .= ' AND t.order_id = ?';
            $params[] = (int) $filters['order_id'];
        }
        if (!empty($filters['status'])) {
            $sql .= ' AND t.task_status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['priority'])) {
            $sql .= ' AND t.priority = ?';
            $params[] = $filters['priority'];
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (t.task_description LIKE ? OR o.product_name LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY t.due_date IS NULL, t.due_date ASC, t.task_id DESC';

        return $this->db->fetchAllAssociative($sql, $params);
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->fetchAssociative(
            self::SELECT . ' WHERE t.task_id = ? LIMIT 1',
            [$id]
        );

        return $row ?: null;
    }

    public function create(array $data): int
    {
        $this->db->executeStatement(
            'INSERT INTO production_tasks
                (order_id, worker_id, task_description, production_instructions,
                 start_date, due_date, task_status, priority, progress_percentage)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['order_id'],
                $data['worker_id'],
                $data['task_description'],
                $data['production_instructions'] ?? null,
                $data['start_date'] ?? null,
                $data['due_date'] ?? null,
                $data['task_status'] ?? 'assigned',
                $data['priority'] ?? 'normal',
                $data['progress_percentage'] ?? 0,
            ]
        );

        return (int) $this->db->lastInsertId('tasks_task_id_seq');
    }

    public function update(int $id, array $data): bool
    {
        $sets = [];
        $params = [];

        $allowed = [
            'order_id' => 'order_id',
            'worker_id' => 'worker_id',
            'task_description' => 'task_description',
            'production_instructions' => 'production_instructions',
            'start_date' => 'start_date',
            'due_date' => 'due_date',
            'task_status' => 'task_status',
            'priority' => 'priority',
            'progress_percentage' => 'progress_percentage',
            'problem_report' => 'problem_report',
            'completion_date' => 'completion_date',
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
            'UPDATE production_tasks SET ' . implode(', ', $sets) . ' WHERE task_id = ?',
            $params
        ) > 0;
    }

    /**
     * Row-lock a task for status updates inside a transaction.
     */
    public function findByIdForUpdate(int $id): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT * FROM production_tasks WHERE task_id = ? FOR UPDATE',
            [$id]
        );

        return $row ?: null;
    }

    public function orderExists(int $orderId): bool
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM orders WHERE order_id = ?',
            [$orderId]
        ) > 0;
    }

    public function orderCustomerId(int $orderId): ?int
    {
        $row = $this->db->fetchAssociative(
            'SELECT customer_id FROM orders WHERE order_id = ?',
            [$orderId]
        );

        return $row ? (int) $row['customer_id'] : null;
    }
}
