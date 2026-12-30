<?php

declare(strict_types=1);

namespace Tests\Integration\Services;

use App\Core\Database;
use App\Services\AuditLogService;
use App\Services\InventoryService;
use App\Services\NotificationService;
use App\Services\OrderService;
use App\Services\ReportService;
use App\Services\TaskService;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DashboardFeaturesIntegrationTest extends TestCase
{
    private Connection $db;
    private TaskService $tasks;
    private InventoryService $inventory;
    private NotificationService $notifications;
    private OrderService $orders;
    private ReportService $reports;
    private AuditLogService $audit;

    private array $userIds = [];
    private array $orderIds = [];
    private array $materialIds = [];
    private array $taskIds = [];
    private array $notificationIds = [];

    private int $managerId;
    private int $workerId;
    private int $customerId;
    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = Database::getConnection();
        $this->tasks = new TaskService();
        $this->inventory = new InventoryService();
        $this->notifications = new NotificationService();
        $this->orders = new OrderService();
        $this->reports = new ReportService();
        $this->audit = new AuditLogService();

        $this->managerId = $this->createUser('MANAGER');
        $this->workerId = $this->createUser('WORKER');
        $this->customerId = $this->createUser('CUSTOMER');
        $this->orderId = $this->createOrder();
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->taskIds as $id) {
                $this->db->delete('production_tasks', ['task_id' => $id]);
            }
            foreach ($this->notificationIds as $id) {
                $this->db->delete('notifications', ['notification_id' => $id]);
            }
            foreach ($this->materialIds as $id) {
                $this->db->delete('stock_transactions', ['material_id' => $id]);
                $this->db->delete('materials', ['material_id' => $id]);
            }
            foreach ($this->orderIds as $id) {
                $this->db->delete('payments', ['order_id' => $id]);
                $this->db->delete('orders', ['order_id' => $id]);
            }
            foreach ($this->userIds as $id) {
                // Service-emitted notifications and audit rows reference the user.
                $this->db->delete('notifications', ['user_id' => $id]);
                $this->db->delete('audit_logs', ['user_id' => $id]);
                $this->db->delete('users', ['user_id' => $id]);
            }
        } finally {
            parent::tearDown();
        }
    }

    /* ---------- Tasks ---------- */

    public function test_manager_creates_task_and_worker_is_notified(): void
    {
        $taskId = $this->tasks->create([
            'order_id' => $this->orderId,
            'worker_id' => $this->workerId,
            'task_description' => 'Assembly test',
            'priority' => 'high',
            'due_date' => '2027-01-31',
        ], $this->managerId);
        $this->taskIds[] = $taskId;

        $task = $this->tasks->getById($taskId, 'MANAGER', $this->managerId);
        self::assertSame('assigned', $task['task_status']);
        self::assertSame('high', $task['priority']);

        $notifs = $this->notifications->listForUser($this->workerId);
        self::assertNotEmpty($notifs);
        $this->notificationIds[] = (int) $notifs[0]['notification_id'];
    }

    public function test_task_rejects_non_worker_assignee(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('active worker');
        $this->tasks->create([
            'order_id' => $this->orderId,
            'worker_id' => $this->customerId,
            'task_description' => 'Bad assignment',
        ], $this->managerId);
    }

    public function test_worker_task_scoping_and_transitions(): void
    {
        $taskId = $this->tasks->create([
            'order_id' => $this->orderId,
            'worker_id' => $this->workerId,
            'task_description' => 'Scoped task',
        ], $this->managerId);
        $this->taskIds[] = $taskId;

        // Worker sees own task.
        $own = $this->tasks->getAll([], 'WORKER', $this->workerId);
        self::assertContains($taskId, array_map(fn($t) => (int) $t['task_id'], $own));

        // Another worker cannot see it (IDOR-safe).
        $otherWorker = $this->createUser('WORKER');
        self::assertNull($this->tasks->getById($taskId, 'WORKER', $otherWorker));
        $otherTasks = $this->tasks->getAll([], 'WORKER', $otherWorker);
        self::assertNotContains($taskId, array_map(fn($t) => (int) $t['task_id'], $otherTasks));

        // Worker cannot jump assigned -> completed.
        try {
            $this->tasks->updateByWorker($taskId, ['task_status' => 'completed'], $this->workerId);
            self::fail('Expected invalid transition');
        } catch (InvalidArgumentException) {
        }

        // Worker can start then complete.
        $this->tasks->updateByWorker($taskId, ['task_status' => 'in_progress', 'progress_percentage' => 50], $this->workerId);
        $done = $this->tasks->updateByWorker($taskId, ['task_status' => 'completed'], $this->workerId);
        self::assertSame('completed', $done['task_status']);
        self::assertNotNull($done['completion_date']);
    }

    /* ---------- Inventory ---------- */

    public function test_stock_transactions_and_negative_guard(): void
    {
        $materialId = $this->inventory->createMaterial([
            'material_name' => 'Test Timber',
            'unit' => 'pcs',
            'quantity_available' => 20,
            'minimum_stock_level' => 5,
        ], $this->managerId);
        $this->materialIds[] = $materialId;

        $this->inventory->recordTransaction([
            'material_id' => $materialId,
            'transaction_type' => 'STOCK_IN',
            'quantity' => 10,
        ], $this->managerId);

        $this->inventory->recordTransaction([
            'material_id' => $materialId,
            'transaction_type' => 'STOCK_OUT',
            'quantity' => 25,
        ], $this->managerId);

        $material = $this->inventory->getMaterial($materialId);
        self::assertSame('5.00', (string) $material['quantity_available']);

        try {
            $this->inventory->recordTransaction([
                'material_id' => $materialId,
                'transaction_type' => 'STOCK_OUT',
                'quantity' => 999,
            ], $this->managerId);
            self::fail('Expected insufficient stock rejection');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Insufficient stock', $e->getMessage());
        }

        // Quantity unchanged after rejected transaction.
        $material = $this->inventory->getMaterial($materialId);
        self::assertSame('5.00', (string) $material['quantity_available']);
    }

    public function test_material_deactivation_preserves_history(): void
    {
        $materialId = $this->inventory->createMaterial([
            'material_name' => 'Deactivatable',
            'unit' => 'kg',
        ], $this->managerId);
        $this->materialIds[] = $materialId;

        $this->inventory->recordTransaction([
            'material_id' => $materialId,
            'transaction_type' => 'STOCK_IN',
            'quantity' => 3,
        ], $this->managerId);

        $this->inventory->deleteMaterial($materialId, $this->managerId);
        $material = $this->inventory->getMaterial($materialId);
        self::assertSame(0, (int) $material['is_active']);
    }

    /* ---------- Notifications ---------- */

    public function test_notification_lifecycle(): void
    {
        $this->notifications->notify($this->customerId, 'Test title', 'Test body', 'test');

        $result = $this->notifications->listForUser($this->customerId);
        $list = $result['items'];
        self::assertNotEmpty($list);
        $first = $list[0];
        $this->notificationIds[] = (int) $first['notification_id'];
        self::assertSame(0, (int) $first['is_read']);
        self::assertGreaterThanOrEqual(1, (int) $result['unread_count']);

        $unread = array_values(array_filter($list, fn($n) => (int) $n['is_read'] === 0));
        self::assertNotEmpty($unread);

        self::assertTrue($this->notifications->markRead((int) $unread[0]['notification_id'], $this->customerId));
        // Cannot mark another user's notification.
        self::assertFalse($this->notifications->markRead((int) $unread[0]['notification_id'], $this->workerId));

        $this->notifications->notify($this->customerId, 'Second', 'Second body');
        $count = $this->notifications->markAllRead($this->customerId);
        self::assertGreaterThanOrEqual(1, $count);
    }

    /* ---------- Deliveries ---------- */

    public function test_delivery_status_transitions(): void
    {
        $result = $this->orders->updateDelivery($this->orderId, [
            'delivery_status' => 'scheduled',
            'expected_delivery_date' => '2027-02-01',
        ], $this->managerId);
        self::assertSame('scheduled', $result['delivery_status']);

        // pending -> delivered is not allowed (must go through scheduled).
        $this->db->update('orders', ['delivery_status' => 'pending'], ['order_id' => $this->orderId]);
        try {
            $this->orders->updateDelivery($this->orderId, ['delivery_status' => 'delivered'], $this->managerId);
            self::fail('Expected invalid delivery transition');
        } catch (InvalidArgumentException) {
        }
    }

    /* ---------- Reports & audit ---------- */

    public function test_report_summary_shape_and_audit_logs(): void
    {
        $summary = $this->reports->summary('2000-01-01', '2100-01-01');
        foreach (['orders', 'revenue', 'tasks', 'inventory', 'deliveries', 'appointments'] as $key) {
            self::assertArrayHasKey($key, $summary);
        }
        self::assertArrayHasKey('received_in_range', $summary['revenue']);

        $logs = $this->audit->getLogs(['limit' => 50]);
        self::assertIsArray($logs);
        foreach ($logs as $log) {
            self::assertArrayNotHasKey('ip_address', $log);
            self::assertArrayNotHasKey('user_agent', $log);
            self::assertArrayNotHasKey('password_hash', $log);
        }
    }

    /* ---------- fixtures ---------- */

    private function createUser(string $role): int
    {
        $suffix = bin2hex(random_bytes(5));
        $this->db->insert('users', [
            'full_name' => 'Dashboard Test ' . $role,
            'username' => 'dtest_' . strtolower($role) . '_' . $suffix,
            'email' => 'dtest_' . strtolower($role) . '_' . $suffix . '@example.test',
            'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            'role' => $role,
            'account_status' => 'ACTIVE',
        ]);
        $id = (int) $this->db->lastInsertId();
        $this->userIds[] = $id;
        return $id;
    }

    private function createOrder(): int
    {
        $this->db->insert('orders', [
            'customer_id' => $this->customerId,
            'created_by' => $this->customerId,
            'product_name' => 'Dashboard Test Product',
            'quantity' => 1,
            'order_status' => 'confirmed',
        ]);
        $id = (int) $this->db->lastInsertId();
        $this->orderIds[] = $id;
        return $id;
    }
}
