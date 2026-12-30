<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\AppointmentController;
use App\Entities\Appointment;
use PHPUnit\Framework\TestCase;

/**
 * Appointment-level authorization rules for show/history endpoints.
 *
 * CUSTOMER -> own appointments only
 * WORKER  -> appointments assigned to them only
 * MANAGER -> all appointments
 */
class AppointmentAccessControlTest extends TestCase
{
    private function controller(): AppointmentController
    {
        return (new \ReflectionClass(AppointmentController::class))
            ->newInstanceWithoutConstructor();
    }

    private function canAccess(Appointment $appointment, string $role, int $userId): bool
    {
        $method = new \ReflectionMethod(AppointmentController::class, 'canAccessAppointment');
        $method->setAccessible(true);

        return $method->invoke($this->controller(), $appointment, $role, $userId);
    }

    private function appointment(int $customerId, ?int $assignedUserId): Appointment
    {
        return new Appointment(
            customerId: $customerId,
            serviceId: 1,
            createdBy: $customerId,
            creationSource: 'CUSTOMER',
            appointmentDate: '2026-01-01',
            startTime: '09:00:00',
            endTime: '10:00:00',
            purpose: 'test',
            assignedUserId: $assignedUserId
        );
    }

    public function testCustomerCanAccessOwnAppointment(): void
    {
        $this->assertTrue($this->canAccess($this->appointment(10, 20), 'CUSTOMER', 10));
    }

    public function testCustomerCannotAccessOtherCustomersAppointment(): void
    {
        $this->assertFalse($this->canAccess($this->appointment(10, 20), 'CUSTOMER', 11));
    }

    public function testWorkerCanAccessAssignedAppointment(): void
    {
        $this->assertTrue($this->canAccess($this->appointment(10, 20), 'WORKER', 20));
    }

    public function testWorkerCannotAccessAppointmentAssignedToAnotherWorker(): void
    {
        $this->assertFalse($this->canAccess($this->appointment(10, 21), 'WORKER', 20));
    }

    public function testWorkerCannotAccessUnassignedAppointment(): void
    {
        $this->assertFalse($this->canAccess($this->appointment(10, null), 'WORKER', 20));
    }

    public function testManagerCanAccessAnyAppointment(): void
    {
        $this->assertTrue($this->canAccess($this->appointment(10, 20), 'MANAGER', 99));
        $this->assertTrue($this->canAccess($this->appointment(10, null), 'MANAGER', 99));
    }

    public function testUnknownRoleDenied(): void
    {
        $this->assertFalse($this->canAccess($this->appointment(10, 20), 'UNKNOWN', 10));
    }
}
