<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\TaskRepository;
use App\Repositories\UserRepository;
use Doctrine\DBAL\Connection;

class TaskService
{
    private TaskRepository $repo;
    private UserRepository $userRepo;
    private AuditLogService $audit;
    private NotificationService $notifications;
    private Connection $db;

    private const STATUSES = ['assigned', 'in_progress', 'completed', 'delayed', 'cancelled'];
    private const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    // status => statuses a worker may move it to
    private const WORKER_TRANSITIONS = [
        'assigned' => ['in_progress'],
        'in_progress' => ['completed'],
        'delayed' => ['in_progress'],
    ];

    // status => statuses a manager may move it to
    private const MANAGER_TRANSITIONS = [
        'assigned' => ['in_progress', 'delayed', 'cancelled'],
        'in_progress' => ['completed', 'delayed', 'cancelled'],
        'delayed' => ['in_progress', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct()
    {
        $this->repo = new TaskRepository();
        $this->userRepo = new UserRepository();
        $this->audit = new AuditLogService();
        $this->notifications = new NotificationService();
        $this->db = Database::getConnection();
    }

    public function getAll(array $filters = [], ?string $role = null, ?int $userId = null): array
    {
        // Workers only ever see their own tasks.
        if ($role === 'WORKER') {
            $filters['worker_id'] = $userId;
        }
        return $this->repo->findAll($filters);
    }

    /**
     * Fetch one task with ownership scoping.
     * Returns null when missing or not accessible (IDOR-safe).
     */
    public function getById(int $id, ?string $role = null, ?int $userId = null): ?array
    {
        $task = $this->repo->findById($id);
        if (!$task) {
            return null;
        }
        if ($role === 'WORKER' && (int) $task['worker_id'] !== (int) $userId) {
            return null;
        }
        return $task;
    }

    /**
     * Manager: create a production task for an order and an active worker.
     */
    public function create(array $data, int $managerId): int
    {
        $orderId = filter_var($data['order_id'] ?? null, FILTER_VALIDATE_INT);
        $workerId = filter_var($data['worker_id'] ?? null, FILTER_VALIDATE_INT);

        if ($orderId === false || $orderId <= 0 || !$this->repo->orderExists($orderId)) {
            throw new \InvalidArgumentException('A valid order is required');
        }

        $worker = $workerId !== false && $workerId > 0 ? $this->userRepo->findById($workerId) : null;
        if (!$worker || $worker->role !== 'WORKER' || $worker->accountStatus !== 'ACTIVE') {
            throw new \InvalidArgumentException('Task must be assigned to an active worker');
        }

        $description = trim((string) ($data['task_description'] ?? ''));
        if ($description === '' || strlen($description) > 5000) {
            throw new \InvalidArgumentException('Task description is required (max 5000 characters)');
        }

        $instructions = $this->nullableString($data['production_instructions'] ?? null, 5000);
        $startDate = $this->nullableDate($data['start_date'] ?? null);
        $dueDate = $this->nullableDate($data['due_date'] ?? null);
        if ($startDate !== null && $dueDate !== null && $dueDate < $startDate) {
            throw new \InvalidArgumentException('Due date cannot be before the start date');
        }

        $priority = strtolower(trim((string) ($data['priority'] ?? 'normal')));
        if (!in_array($priority, self::PRIORITIES, true)) {
            throw new \InvalidArgumentException('Invalid task priority');
        }

        $this->db->beginTransaction();
        try {
            $taskId = $this->repo->create([
                'order_id' => $orderId,
                'worker_id' => $workerId,
                'task_description' => $description,
                'production_instructions' => $instructions,
                'start_date' => $startDate,
                'due_date' => $dueDate,
                'task_status' => 'assigned',
                'priority' => $priority,
                'progress_percentage' => 0,
            ]);

            $this->audit->record($managerId, 'CREATE', 'task', $taskId);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        $this->notifications->notify(
            $workerId,
            'New production task assigned',
            "Task #{$taskId} for order #{$orderId}: {$description}",
            'task_assigned'
        );

        return $taskId;
    }

    /**
     * Manager: update any task field including reassignment and status.
     */
    public function updateByManager(int $id, array $data, int $managerId): array
    {
        $task = $this->repo->findById($id);
        if (!$task) {
            throw new \InvalidArgumentException('Task not found');
        }

        $update = [];

        if (array_key_exists('order_id', $data)) {
            $orderId = filter_var($data['order_id'], FILTER_VALIDATE_INT);
            if ($orderId === false || $orderId <= 0 || !$this->repo->orderExists($orderId)) {
                throw new \InvalidArgumentException('A valid order is required');
            }
            $update['order_id'] = $orderId;
        }

        if (array_key_exists('worker_id', $data)) {
            $workerId = filter_var($data['worker_id'], FILTER_VALIDATE_INT);
            $worker = $workerId !== false && $workerId > 0 ? $this->userRepo->findById($workerId) : null;
            if (!$worker || $worker->role !== 'WORKER' || $worker->accountStatus !== 'ACTIVE') {
                throw new \InvalidArgumentException('Task must be assigned to an active worker');
            }
            $update['worker_id'] = $workerId;
        }

        if (array_key_exists('task_description', $data)) {
            $description = trim((string) $data['task_description']);
            if ($description === '' || strlen($description) > 5000) {
                throw new \InvalidArgumentException('Task description is required (max 5000 characters)');
            }
            $update['task_description'] = $description;
        }

        foreach (['production_instructions' => 5000] as $field => $max) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $this->nullableString($data[$field], $max);
            }
        }

        foreach (['start_date', 'due_date'] as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $this->nullableDate($data[$field]);
            }
        }
        if (isset($update['start_date'], $update['due_date'])
            && $update['start_date'] !== null && $update['due_date'] !== null
            && $update['due_date'] < $update['start_date']) {
            throw new \InvalidArgumentException('Due date cannot be before the start date');
        }

        if (array_key_exists('priority', $data)) {
            $priority = strtolower(trim((string) $data['priority']));
            if (!in_array($priority, self::PRIORITIES, true)) {
                throw new \InvalidArgumentException('Invalid task priority');
            }
            $update['priority'] = $priority;
        }

        if (array_key_exists('task_status', $data)) {
            $newStatus = strtolower(trim((string) $data['task_status']));
            if (!in_array($newStatus, self::STATUSES, true)) {
                throw new \InvalidArgumentException('Invalid task status');
            }
            $this->assertTransition($task['task_status'], $newStatus, 'MANAGER');
            $update['task_status'] = $newStatus;
            $update['completion_date'] = $newStatus === 'completed'
                ? ($task['completion_date'] ?? date('Y-m-d'))
                : null;
        }

        if (array_key_exists('progress_percentage', $data)) {
            $progress = filter_var($data['progress_percentage'], FILTER_VALIDATE_INT);
            if ($progress === false || $progress < 0 || $progress > 100) {
                throw new \InvalidArgumentException('Progress must be a whole number between 0 and 100');
            }
            $update['progress_percentage'] = $progress;
        }

        if (array_key_exists('problem_report', $data)) {
            $update['problem_report'] = $this->nullableString($data['problem_report'], 5000);
        }

        if (!$update) {
            throw new \InvalidArgumentException('No updatable fields provided');
        }

        $reassigned = isset($update['worker_id']) && (int) $update['worker_id'] !== (int) $task['worker_id'];
        $statusChanged = isset($update['task_status']) && $update['task_status'] !== $task['task_status'];

        $this->db->beginTransaction();
        try {
            $this->repo->update($id, $update);
            $this->audit->record($managerId, 'UPDATE', 'task', $id);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        // Notify the (possibly new) assignee and the order's customer.
        $notifyWorkerId = $reassigned ? (int) $update['worker_id'] : (int) $task['worker_id'];
        $this->notifications->notify(
            $notifyWorkerId,
            'Task updated',
            "Task #{$id} for order #{$task['order_id']} was updated by the manager.",
            'task_update'
        );
        if ($statusChanged && $update['task_status'] === 'completed') {
            $customerId = $this->repo->orderCustomerId((int) $task['order_id']);
            if ($customerId) {
                $this->notifications->notify(
                    $customerId,
                    'Production task completed',
                    "A production task for your order #{$task['order_id']} was marked completed.",
                    'task_completed'
                );
            }
        }

        return $this->repo->findById($id);
    }

    /**
     * Worker: update only permitted fields on their own task.
     */
    public function updateByWorker(int $id, array $data, int $workerId): array
    {
        $this->db->beginTransaction();
        try {
            $task = $this->repo->findByIdForUpdate($id);
            if (!$task) {
                throw new \InvalidArgumentException('Task not found');
            }
            if ((int) $task['worker_id'] !== $workerId) {
                throw new \InvalidArgumentException('Task not found');
            }

            $update = [];

            if (array_key_exists('task_status', $data)) {
                $newStatus = strtolower(trim((string) $data['task_status']));
                if (!in_array($newStatus, self::STATUSES, true)) {
                    throw new \InvalidArgumentException('Invalid task status');
                }
                $this->assertTransition($task['task_status'], $newStatus, 'WORKER');
                $update['task_status'] = $newStatus;
                $update['completion_date'] = $newStatus === 'completed'
                    ? ($task['completion_date'] ?? date('Y-m-d'))
                    : null;
            }

            if (array_key_exists('progress_percentage', $data)) {
                $progress = filter_var($data['progress_percentage'], FILTER_VALIDATE_INT);
                if ($progress === false || $progress < 0 || $progress > 100) {
                    throw new \InvalidArgumentException('Progress must be a whole number between 0 and 100');
                }
                $update['progress_percentage'] = $progress;
            }

            if (array_key_exists('problem_report', $data)) {
                $update['problem_report'] = $this->nullableString($data['problem_report'], 5000);
            }

            if (!$update) {
                throw new \InvalidArgumentException('No updatable fields provided');
            }

            $this->repo->update($id, $update);
            $this->audit->record($workerId, 'UPDATE', 'task', $id);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        if (($update['task_status'] ?? null) === 'completed') {
            $customerId = $this->repo->orderCustomerId((int) $task['order_id']);
            if ($customerId) {
                $this->notifications->notify(
                    $customerId,
                    'Production task completed',
                    "A production task for your order #{$task['order_id']} was marked completed.",
                    'task_completed'
                );
            }
        }

        return $this->repo->findById($id);
    }

    private function assertTransition(string $from, string $to, string $role): void
    {
        if ($from === $to) {
            return;
        }
        $map = $role === 'WORKER' ? self::WORKER_TRANSITIONS : self::MANAGER_TRANSITIONS;
        if (!in_array($to, $map[$from] ?? [], true)) {
            throw new \InvalidArgumentException("Cannot move task from '{$from}' to '{$to}'");
        }
    }

    private function nullableString(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        if (strlen($v) > $max) {
            throw new \InvalidArgumentException("Value exceeds {$max} characters");
        }
        return $v;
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
