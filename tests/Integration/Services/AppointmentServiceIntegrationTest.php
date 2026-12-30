<?php

declare(strict_types=1);

namespace Tests\Integration\Services;

use App\Core\Database;
use App\Services\AppointmentService;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AppointmentServiceIntegrationTest extends TestCase
{
    private Connection $db;
    private AppointmentService $service;

    private array $userIds = [];
    private array $serviceIds = [];
    private array $appointmentIds = [];

    private int $customerId;
    private int $managerId;
    private int $workshopServiceId;

    protected function setUp(): void
    {
        parent::setUp();

        // The PHPUnit bootstrap has already connected to craftflow_test.
        $this->db = Database::getConnection();
        $this->service = new AppointmentService();

        $this->customerId = $this->createUser('CUSTOMER');
        $this->managerId = $this->createUser('MANAGER');
        $this->workshopServiceId = $this->createService();
    }

    protected function tearDown(): void
    {
        try {
            // Delete only appointments created by this test instance.
            foreach ($this->appointmentIds as $id) {
                $this->db->delete('appointments', ['id' => $id]);
            }

            foreach ($this->serviceIds as $id) {
                $this->db->delete('services', ['service_id' => $id]);
            }

            foreach ($this->userIds as $id) {
                $this->db->delete('users', ['user_id' => $id]);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_customer_creation_starts_pending_and_writes_history(): void
    {
        $appointment = $this->createAppointment();

        self::assertSame('PENDING', $appointment->status);
        self::assertSame($this->customerId, $appointment->customerId);

        $history = $this->historyRows($appointment->id);

        self::assertCount(1, $history);
        self::assertNull($history[0]['old_status']);
        self::assertSame('PENDING', $history[0]['new_status']);
        self::assertSame($this->customerId, (int) $history[0]['changed_by']);
    }

    public function test_manager_approval_confirms_appointment_and_writes_history(): void
    {
        $appointment = $this->createAppointment();

        $approved = $this->service->approve(
            $appointment->id,
            $this->managerId,
            'Approved by integration test'
        );

        self::assertSame('CONFIRMED', $approved->status);
        self::assertSame(
            'Approved by integration test',
            $approved->managerNotes
        );

        $history = $this->historyRows($appointment->id);

        self::assertCount(2, $history);
        self::assertSame('PENDING', $history[1]['old_status']);
        self::assertSame('CONFIRMED', $history[1]['new_status']);
        self::assertSame($this->managerId, (int) $history[1]['changed_by']);
    }

    public function test_customer_rescheduling_creates_reschedule_request(): void
    {
        $appointment = $this->createAppointment();

        $newDate = date('Y-m-d', strtotime('+31 days'));

        $rescheduled = $this->service->reschedule(
            $appointment->id,
            [
                'appointment_date' => $newDate,
                'start_time' => '11:00:00',
                'end_time' => '12:00:00',
            ],
            $this->customerId,
            null
        );

        self::assertSame('RESCHEDULE_REQUESTED', $rescheduled->status);
        self::assertSame($newDate, $rescheduled->appointmentDate);
        self::assertSame('11:00:00', $rescheduled->startTime);

        $history = $this->historyRows($appointment->id);

        self::assertCount(2, $history);
        self::assertSame('PENDING', $history[1]['old_status']);
        self::assertSame(
            'RESCHEDULE_REQUESTED',
            $history[1]['new_status']
        );
        self::assertSame($this->customerId, (int) $history[1]['changed_by']);
    }
        public function test_customer_cannot_reschedule_another_customers_appointment(): void
    {
        $anotherCustomerId = $this->createUser('CUSTOMER');

        $appointment = $this->createAppointment([
            'customer_id' => $anotherCustomerId,
            'created_by' => $anotherCustomerId,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Access denied');

        $this->service->reschedule(
            $appointment->id,
            [
                'appointment_date' => date('Y-m-d', strtotime('+32 days')),
                'start_time' => '11:00:00',
                'end_time' => '12:00:00',
            ],
            $this->customerId,
            null
        );
    }

    public function test_assign_worker_succeeds_for_active_worker(): void
    {
        $workerId = $this->createUser('WORKER');
        $appointment = $this->createAppointment();

        $assigned = $this->service->assignWorker($appointment->id, $workerId, $this->managerId);

        self::assertSame($workerId, $assigned->assignedUserId);
    }

    public function test_assign_worker_rejects_inactive_worker(): void
    {
        $workerId = $this->createUser('WORKER', 'INACTIVE');
        $appointment = $this->createAppointment();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid worker assignment');

        $this->service->assignWorker($appointment->id, $workerId, $this->managerId);
    }

    public function test_assign_worker_rejects_non_worker_roles(): void
    {
        $customerAsWorker = $this->customerId;
        $managerAsWorker = $this->managerId;

        $i = 0;
        foreach ([$customerAsWorker, $managerAsWorker] as $targetId) {
            $appointment = $this->createAppointment([
                'start_time' => $i === 0 ? '10:00:00' : '14:00:00',
                'end_time' => $i === 0 ? '11:00:00' : '15:00:00',
            ]);
            $i++;

            try {
                $this->service->assignWorker($appointment->id, $targetId, $this->managerId);
                self::fail('Expected InvalidArgumentException for non-worker target.');
            } catch (InvalidArgumentException $e) {
                self::assertSame('Invalid worker assignment', $e->getMessage());
            }
        }
    }

    public function test_assign_worker_rejects_nonexistent_user(): void
    {
        $appointment = $this->createAppointment();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid worker assignment');

        $this->service->assignWorker($appointment->id, 999999, $this->managerId);
    }

    public function test_pending_appointment_blocks_overlapping_slot(): void
    {
        $this->createAppointment(); // PENDING, default 10:00-11:00

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not available');

        $this->createAppointment(); // identical slot
    }

    public function test_confirmed_appointment_blocks_overlapping_slot(): void
    {
        $this->createAppointment([
            'creation_source' => 'MANAGER',
            'created_by' => $this->managerId,
        ]); // CONFIRMED

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not available');

        $this->createAppointment();
    }

    public function test_cancelled_and_rejected_do_not_block(): void
    {
        $slots = [
            ['start_time' => '10:00:00', 'end_time' => '11:00:00', 'probe_start' => '10:30:00', 'probe_end' => '10:45:00'],
            ['start_time' => '14:00:00', 'end_time' => '15:00:00', 'probe_start' => '14:30:00', 'probe_end' => '14:45:00'],
        ];

        foreach (['CANCELLED', 'REJECTED'] as $i => $status) {
            $slot = $slots[$i];
            $a = $this->createAppointment([
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
            ]);
            $this->db->executeStatement(
                'UPDATE appointments SET status = ? WHERE id = ?',
                [$status, $a->id]
            );

            $b = $this->createAppointment([
                'start_time' => $slot['probe_start'],
                'end_time' => $slot['probe_end'],
            ]);
            self::assertNotNull($b->id);
        }
    }

    public function test_different_workers_may_overlap_same_worker_may_not(): void
    {
        $workerA = $this->createUser('WORKER');
        $workerB = $this->createUser('WORKER');

        $this->createAppointment(['assigned_user_id' => $workerA]);
        // Different worker, same slot: allowed.
        $this->createAppointment(['assigned_user_id' => $workerB]);

        // Same worker, overlapping slot: rejected.
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not available at this time');

        $this->createAppointment(['assigned_user_id' => $workerA]);
    }

    public function test_back_to_back_appointments_are_allowed(): void
    {
        $this->createAppointment(); // 10:00-11:00

        $b = $this->createAppointment([
            'start_time' => '11:00:00',
            'end_time' => '12:00:00',
        ]);

        self::assertNotNull($b->id);
    }

    public function test_reschedule_does_not_conflict_with_itself(): void
    {
        $a = $this->createAppointment();

        $rescheduled = $this->service->reschedule(
            $a->id,
            [
                'appointment_date' => $a->appointmentDate,
                'start_time' => '10:30:00',
                'end_time' => '11:30:00',
            ],
            $this->customerId,
            null
        );

        // Overlaps its own original slot but must not count itself as a conflict.
        self::assertSame('10:30:00', $rescheduled->startTime);
    }

    public function test_reschedule_requested_blocks_overlapping_slot(): void
    {
        $a = $this->createAppointment();
        $this->service->reschedule(
            $a->id,
            [
                'appointment_date' => $a->appointmentDate,
                'start_time' => '10:00:00',
                'end_time' => '11:00:00',
            ],
            $this->customerId,
            null
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not available');

        $this->createAppointment();
    }

    public function test_concurrent_overlapping_bookings_for_same_worker_only_one_succeeds(): void
    {
        $workerId = $this->createUser('WORKER');
        $date = $this->uniqueDate();
        $start = '09:00:00';
        $end = '10:00:00';

        $attempts = [];
        for ($i = 0; $i < 6; $i++) {
            $attempts[] = [
                (string) $this->customerId,
                (string) $this->workshopServiceId,
                (string) $workerId,
                $date,
                $start,
                $end,
            ];
        }

        $results = $this->runBookingAttemptsInParallel($attempts);

        $succeeded = array_values(array_filter($results, static fn (array $r) => $r['ok']));
        self::assertCount(1, $succeeded, 'Exactly one concurrent booking may succeed');
        self::assertCount(5, array_filter($results, static fn (array $r) => !$r['ok']));

        foreach ($succeeded as $win) {
            $this->appointmentIds[] = (int) $win['id'];
        }

        // The database must contain exactly one blocking appointment for the slot.
        $count = (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM appointments
             WHERE assigned_user_id = ? AND appointment_date = ?
             AND status IN ('PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED')",
            [$workerId, $date]
        );
        self::assertSame(1, $count);
    }

    public function test_concurrent_bookings_for_different_workers_both_succeed(): void
    {
        $workerA = $this->createUser('WORKER');
        $workerB = $this->createUser('WORKER');
        $date = $this->uniqueDate();
        $start = '13:00:00';
        $end = '14:00:00';

        $results = $this->runBookingAttemptsInParallel([
            [(string) $this->customerId, (string) $this->workshopServiceId, (string) $workerA, $date, $start, $end],
            [(string) $this->customerId, (string) $this->workshopServiceId, (string) $workerB, $date, $start, $end],
            [(string) $this->customerId, (string) $this->workshopServiceId, (string) $workerA, $date, $start, $end],
            [(string) $this->customerId, (string) $this->workshopServiceId, (string) $workerB, $date, $start, $end],
        ]);

        // Each worker gets exactly one booking; the duplicate attempts per worker fail.
        $succeeded = array_values(array_filter($results, static fn (array $r) => $r['ok']));
        self::assertCount(2, $succeeded, 'One booking per worker should succeed');

        foreach ($succeeded as $win) {
            $this->appointmentIds[] = (int) $win['id'];
        }
    }

    /**
     * Spawn real OS processes that each attempt a booking through
     * AppointmentService::create() against craftflow_test. All processes are
     * launched before any output is read, so the bookings genuinely overlap.
     *
     * @param array<int, array<int, string>> $argSets
     * @return array<int, array{ok: bool, id?: int, error?: string}>
     */
    private function runBookingAttemptsInParallel(array $argSets): array
    {
        $script = dirname(__DIR__, 2) . '/Concurrency/booking_attempt.php';
        self::assertFileExists($script);

        $pipes = [];
        foreach ($argSets as $args) {
            $cmd = escapeshellarg(PHP_BINARY)
                . ' ' . escapeshellarg($script)
                . ' ' . implode(' ', array_map('escapeshellarg', $args))
                . ' 2>&1';
            $pipes[] = popen($cmd, 'r');
            self::assertIsResource($pipes[count($pipes) - 1] ?? null);
        }

        $results = [];
        foreach ($pipes as $pipe) {
            $output = stream_get_contents($pipe);
            pclose($pipe);

            $line = trim((string) substr((string) strrchr((string) $output, "\n"), 1));
            if ($line === '') {
                $line = trim((string) $output);
            }
            $decoded = json_decode($line, true);
            $results[] = is_array($decoded) ? $decoded : ['ok' => false, 'error' => 'unparseable: ' . $output];
        }

        return $results;
    }

    private function uniqueDate(): string
    {
        // Far-future random date avoids collisions with other tests' fixed dates.
        return date('Y-m-d', strtotime('+' . random_int(60, 400) . ' days'));
    }

    private function createUser(string $role, string $status = 'ACTIVE'): int
    {
        $suffix = bin2hex(random_bytes(5));

        $this->db->insert('users', [
            'full_name' => 'Integration Test ' . $role,
            'username' => 'test_' . strtolower($role) . '_' . $suffix,
            'email' => 'test_' . strtolower($role) . '_' . $suffix . '@example.test',
            'password_hash' => password_hash(
                bin2hex(random_bytes(16)),
                PASSWORD_DEFAULT
            ),
            'role' => $role,
            'account_status' => $status,
        ]);

        $id = (int) $this->db->lastInsertId();

        $this->userIds[] = $id;

        return $id;
    }

    private function createService(): int
    {
        $suffix = bin2hex(random_bytes(5));

        $this->db->insert('services', [
            'service_name' => 'Integration Test Service ' . $suffix,
            'description' => 'Created for automated integration testing',
            'duration_minutes' => 60,
            'is_active' => 1,
        ]);

        $id = (int) $this->db->lastInsertId();

        $this->serviceIds[] = $id;

        return $id;
    }

    private function createAppointment(array $overrides = []): \App\Entities\Appointment
    {
        $data = array_merge([
            'customer_id' => $this->customerId,
            'service_id' => $this->workshopServiceId,
            'created_by' => $this->customerId,
            'creation_source' => 'CUSTOMER',
            'appointment_date' => date('Y-m-d', strtotime('+30 days')),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'purpose' => 'Integration test appointment',
        ], $overrides);

        $appointment = $this->service->create($data);

        $this->appointmentIds[] = $appointment->id;

        return $appointment;
    }

    private function historyRows(int $appointmentId): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT *
             FROM appointment_status_history
             WHERE appointment_id = ?
             ORDER BY id ASC',
            [$appointmentId]
        );
    }
}
