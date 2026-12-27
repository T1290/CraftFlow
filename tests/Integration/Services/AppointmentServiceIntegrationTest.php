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

    private function createUser(string $role): int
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
            'account_status' => 'ACTIVE',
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
