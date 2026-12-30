<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Entities\Appointment;
use App\Entities\AppointmentStatusHistory;
use App\Repositories\AppointmentRepository;
use App\Repositories\AppointmentStatusHistoryRepository;
use App\Repositories\ServiceRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;

/**
 * Appointment Service
 *
 * Implements all appointment business logic including:
 * creation, approval, rejection, rescheduling, cancellation,
 * completion, no-show recording, worker assignment, and availability checks.
 */
class AppointmentService
{
    private AppointmentRepository $appointmentRepo;
    private AppointmentStatusHistoryRepository $historyRepo;
    private ServiceRepository $serviceRepo;
    private Connection $db;
    private ?NotificationService $notifications = null;
    private SlotLockInterface $slotLock;

    public function __construct(?NotificationService $notifications = null, ?SlotLockInterface $slotLock = null)
    {
        $this->appointmentRepo = new AppointmentRepository();
        $this->historyRepo = new AppointmentStatusHistoryRepository();
        $this->serviceRepo = new ServiceRepository();
        $this->db = Database::getConnection();
        $this->notifications = $notifications;
        $this->slotLock = $slotLock ?? new DatabaseSlotLock($this->db);
    }

    /**
     * Get all appointments with optional filters.
     */
    public function getAll(?string $status = null, ?string $date = null, ?int $customerId = null, ?int $workerId = null): array
    {
        return $this->appointmentRepo->findAll($status, $date, $customerId, $workerId);
    }

    /**
     * Get appointment by ID with customer ownership check.
     */
    public function getById(int $id, ?int $customerId = null): ?Appointment
    {
        $appointment = $this->appointmentRepo->findById($id);

        if (!$appointment) {
            return null;
        }

        // If customerId is provided, ensure ownership
        if ($customerId !== null && $appointment->customerId !== $customerId) {
            return null;
        }

        return $appointment;
    }

    /**
     * Create a new appointment.
     *
     * @throws \InvalidArgumentException if validation or business rules fail
     * @throws \Doctrine\DBAL\Exception if database operation fails
     */
    public function create(array $data): Appointment
    {
        // Serialize all appointment writes for this date: the workshop-wide
        // conflict check spans every worker, so the date is the lock resource.
        $lockKey = 'appt-date:' . (string) ($data['appointment_date'] ?? '');
        $this->slotLock->acquire($lockKey);

        try {
            $this->db->beginTransaction();

            try {
            // Validate customer exists and is an active customer
            if (!$this->isActiveCustomer((int) ($data['customer_id'] ?? 0))) {
                throw new \InvalidArgumentException('Selected customer not found or inactive');
            }

            // Validate service exists
            $service = $this->serviceRepo->findById((int) $data['service_id']);
            if (!$service || !$service->isActive) {
                throw new \InvalidArgumentException('Service not found or inactive');
            }

            // Check for workshop-wide conflicts (if no worker assigned yet)
            if (empty($data['assigned_user_id'])) {
                if ($this->appointmentRepo->hasWorkshopConflict(
                    $data['appointment_date'],
                    $data['start_time'],
                    $data['end_time']
                )) {
                    throw new \InvalidArgumentException('The requested time slot is not available');
                }
            } else {
                $assignedWorkerId = (int) $data['assigned_user_id'];
                if (!$this->isActiveWorker($assignedWorkerId)) {
                    throw new \InvalidArgumentException('Invalid worker assignment');
                }
                // Check worker-specific conflict
                if ($this->appointmentRepo->hasConflict(
                    $assignedWorkerId,
                    $data['appointment_date'],
                    $data['start_time'],
                    $data['end_time']
                )) {
                    throw new \InvalidArgumentException('The selected worker is not available at this time');
                }
            }

            // Determine creation source
            $creationSource = $data['creation_source'] ?? 'CUSTOMER';
            if (!in_array($creationSource, ['CUSTOMER', 'MANAGER'], true)) {
                $creationSource = 'CUSTOMER';
            }

            // Customer-created appointments start as PENDING
            // Manager-created appointments can be CONFIRMED directly
            $status = ($creationSource === 'MANAGER') ? 'CONFIRMED' : 'PENDING';

            $appointment = new Appointment(
                customerId: (int) $data['customer_id'],
                serviceId: (int) $data['service_id'],
                createdBy: (int) $data['created_by'],
                creationSource: $creationSource,
                appointmentDate: $data['appointment_date'],
                startTime: $data['start_time'],
                endTime: $data['end_time'],
                purpose: $data['purpose'],
                assignedUserId: $data['assigned_user_id'] ?? null,
                description: $data['description'] ?? null,
                status: $status,
                managerNotes: $data['manager_notes'] ?? null,
            );

            $appointmentId = $this->appointmentRepo->create($appointment);
            $appointment->id = $appointmentId;

            // Record status history
            $history = new AppointmentStatusHistory(
                appointmentId: $appointmentId,
                oldStatus: null,
                newStatus: $status,
                changedBy: (int) $data['created_by'],
                changeReason: 'Appointment created',
                newDate: $data['appointment_date'],
                newStartTime: $data['start_time'],
            );
            $this->historyRepo->create($history);

            $this->db->commit();

            if ($creationSource === 'MANAGER') {
                $this->notify(
                    (int) $appointment->customerId,
                    'Appointment scheduled',
                    'Your appointment on ' . $appointment->appointmentDate . ' has been scheduled and confirmed.',
                    'appointment',
                    $appointmentId
                );
                if ($appointment->assignedUserId !== null) {
                    $this->notify(
                        (int) $appointment->assignedUserId,
                        'New appointment assigned',
                        'You have been assigned to an appointment on ' . $appointment->appointmentDate . '.',
                        'appointment',
                        $appointmentId
                    );
                }
            }

            return $appointment;
            } catch (\Throwable $e) {
                $this->db->rollBack();
                throw $e;
            }
        } finally {
            $this->slotLock->release($lockKey);
        }
    }

    /**
     * Approve a pending appointment (Manager only).
     */
    public function approve(int $id, int $managerId, ?string $notes = null): Appointment
    {
        $this->db->beginTransaction();

        try {
            $appointment = $this->appointmentRepo->findById($id);
            if (!$appointment) {
                throw new \InvalidArgumentException('Appointment not found');
            }

            $allowedStatuses = ['PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED'];

            if (!in_array($appointment->status, $allowedStatuses, true)) {
                throw new \InvalidArgumentException(
                    'Cannot reschedule an appointment with status ' . $appointment->status
                );
            }

            if ($appointment->status !== 'PENDING') {
                throw new \InvalidArgumentException('Only pending appointments can be approved');
            }

            // Check worker availability if assigning
            if ($appointment->assignedUserId !== null) {
                if ($this->appointmentRepo->hasConflict(
                    $appointment->assignedUserId,
                    $appointment->appointmentDate,
                    $appointment->startTime,
                    $appointment->endTime,
                    $id
                )) {
                    throw new \InvalidArgumentException('The assigned worker is not available at this time');
                }
            }

            $oldStatus = $appointment->status;
            $oldDate = $appointment->appointmentDate;
            $oldStartTime = $appointment->startTime;

            $appointment->status = 'CONFIRMED';
            if ($notes !== null) {
                $appointment->managerNotes = $notes;
            }

            $this->appointmentRepo->update($appointment);

            // Record status history
            $history = new AppointmentStatusHistory(
                appointmentId: $id,
                changedBy: $managerId,
                oldStatus: $oldStatus,
                newStatus: 'CONFIRMED',
                changeReason: 'Appointment approved by manager',
                oldDate: $oldDate,
                newDate: $appointment->appointmentDate,
                oldStartTime: $oldStartTime,
                newStartTime: $appointment->startTime,
            );
            $this->historyRepo->create($history);

            $this->db->commit();

            $this->notify(
                (int) $appointment->customerId,
                'Appointment confirmed',
                'Your appointment has been confirmed.',
                'appointment',
                $id
            );

            return $appointment;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Reject an appointment (Manager only).
     */
public function reject(
    int $id,
    int $managerId,
    string $reason,
    ?string $userRole
): Appointment {
    if (!in_array($userRole, ['MANAGER'], true)) {
        throw new \InvalidArgumentException(
            'Only managers can reject appointments'
        );
    }
    

    $this->db->beginTransaction();

        try {
            $appointment = $this->appointmentRepo->findById($id);
            if (!$appointment) {
                throw new \InvalidArgumentException('Appointment not found');
            }

            $allowedStatuses = ['PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED'];

            if (!in_array($appointment->status, $allowedStatuses, true)) {
                throw new \InvalidArgumentException(
                    'Cannot reschedule an appointment with status ' . $appointment->status
                );
            }

            if ($appointment->status !== 'PENDING' && $appointment->status !== 'RESCHEDULE_REQUESTED') {
                throw new \InvalidArgumentException('Only pending or reschedule-requested appointments can be rejected');
            }

            $oldStatus = $appointment->status;
            $oldDate = $appointment->appointmentDate;
            $oldStartTime = $appointment->startTime;

            $appointment->status = 'REJECTED';
            $appointment->managerNotes = $reason;

            $this->appointmentRepo->update($appointment);

            // Record status history
            $history = new AppointmentStatusHistory(
                appointmentId: $id,
                changedBy: $managerId,
                oldStatus: $oldStatus,
                newStatus: 'REJECTED',
                changeReason: 'Appointment rejected: ' . $reason,
                oldDate: $oldDate,
                newDate: $appointment->appointmentDate,
                oldStartTime: $oldStartTime,
                newStartTime: $appointment->startTime,
            );
            $this->historyRepo->create($history);

            $this->db->commit();

            $this->notify(
                (int) $appointment->customerId,
                'Appointment rejected',
                'Your appointment request was rejected: ' . $reason,
                'appointment',
                $id
            );

            return $appointment;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Request or perform rescheduling.
     *
     * If $customerId is provided, this is a customer request (status -> RESCHEDULE_REQUESTED).
     * If $managerId is provided, this is a manager direct reschedule (status -> CONFIRMED).
     */
    public function reschedule(int $id, array $data, ?int $customerId = null, ?int $managerId = null): Appointment
    {
        // Serialize writes for the target date — the moved appointment will
        // occupy a slot there and must not race a concurrent booking.
        $lockKey = 'appt-date:' . (string) ($data['appointment_date'] ?? '');
        $this->slotLock->acquire($lockKey);

        try {
            $this->db->beginTransaction();

            try {
            $appointment = $this->appointmentRepo->findById($id);
            if (!$appointment) {
                throw new \InvalidArgumentException('Appointment not found');
            }

            $allowedStatuses = ['PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED'];

            if (!in_array($appointment->status, $allowedStatuses, true)) {
                throw new \InvalidArgumentException(
                    'Cannot reschedule an appointment with status ' . $appointment->status
                );
            }

// Exactly one authorized actor must perform the reschedule.
if (($customerId === null) === ($managerId === null)) {
    throw new \InvalidArgumentException('Invalid reschedule authorization');
}

// Customer can only request reschedule on their own appointment.
if ($customerId !== null) {
    if ($appointment->customerId !== $customerId) {
        throw new \InvalidArgumentException('Access denied');
    }

    // Customers cannot assign or change workers.
    if (isset($data['assigned_user_id'])) {
        throw new \InvalidArgumentException(
            'Customers cannot change worker assignments'
        );
    }
}

// Determine the worker for the rescheduled appointment.
$workerId = $appointment->assignedUserId;

// Only managers can change worker assignments.
if ($managerId !== null && isset($data['assigned_user_id'])) {
    $assignedWorkerId = filter_var(
        $data['assigned_user_id'],
        FILTER_VALIDATE_INT
    );

    if ($assignedWorkerId === false || !$this->isActiveWorker($assignedWorkerId)) {
        throw new \InvalidArgumentException(
            'The selected user is not an active worker'
        );
    }

    $workerId = $assignedWorkerId;
}

// Verify that an existing assigned worker is still active.
if ($workerId !== null && !$this->isActiveWorker((int) $workerId)) {
    throw new \InvalidArgumentException(
        'The currently assigned worker is no longer active'
    );
}

// Check availability for the new time slot.
if ($workerId !== null) {
    if ($this->appointmentRepo->hasConflict(
        (int) $workerId,
        $data['appointment_date'],
        $data['start_time'],
        $data['end_time'],
        $id
    )) {
        throw new \InvalidArgumentException(
            'The selected worker is not available at the new time'
        );
    }
} else {
    // Unassigned appointments are workshop-wide bookings, matching create().
    if ($this->appointmentRepo->hasWorkshopConflict(
        $data['appointment_date'],
        $data['start_time'],
        $data['end_time'],
        $id
    )) {
        throw new \InvalidArgumentException(
            'The requested time slot is not available'
        );
    }
}

            $oldStatus = $appointment->status;
            $oldDate = $appointment->appointmentDate;
            $oldStartTime = $appointment->startTime;

            // Update appointment scheduling
            $this->appointmentRepo->reschedule(
                $id,
                $data['appointment_date'],
                $data['start_time'],
                $data['end_time']
            );
            if ($managerId !== null && isset($data['assigned_user_id'])) {
                $this->appointmentRepo->assignWorker($id, $assignedWorkerId);
            }

            // Determine new status
            if ($managerId !== null) {
                $newStatus = 'CONFIRMED';
                $changeReason = 'Appointment rescheduled by manager';
            } else {
                $newStatus = 'RESCHEDULE_REQUESTED';
                $changeReason = 'Reschedule requested by customer';
            }

            $appointment->appointmentDate = $data['appointment_date'];
            $appointment->startTime = $data['start_time'];
            $appointment->endTime = $data['end_time'];
            $appointment->status = $newStatus;

            if (isset($data['assigned_user_id'])) {
                $appointment->assignedUserId = (int) $data['assigned_user_id'];
            }
            $this->appointmentRepo->updateStatus($id, $newStatus);
            // Record status history
            $history = new AppointmentStatusHistory(
                appointmentId: $id,
                changedBy: $managerId ?? $customerId,
                oldStatus: $oldStatus,
                newStatus: $newStatus,
                changeReason: $changeReason,
                oldDate: $oldDate,
                newDate: $data['appointment_date'],
                oldStartTime: $oldStartTime,
                newStartTime: $data['start_time'],
            );
            $this->historyRepo->create($history);

            $this->db->commit();

            $updated = $this->appointmentRepo->findById($id) ?? $appointment;

            if ($managerId !== null) {
                $this->notify(
                    (int) $updated->customerId,
                    'Appointment rescheduled',
                    'Your appointment was rescheduled to ' . $updated->appointmentDate . ' ' . $updated->startTime . '.',
                    'appointment',
                    $id
                );
            }

            return $updated;
            } catch (\Throwable $e) {
                $this->db->rollBack();
                throw $e;
            }
        } finally {
            $this->slotLock->release($lockKey);
        }
    }

    /**
     * Cancel an appointment (Customer or Manager).
     */
    public function cancel(int $id, int $userId, string $userRole, ?string $reason = null): Appointment
    {

        if (!in_array($userRole, ['CUSTOMER', 'MANAGER'], true)) {
    throw new \InvalidArgumentException(
        'Only customers and managers can cancel appointments'
    );
}
        $this->db->beginTransaction();

        try {
            $appointment = $this->appointmentRepo->findById($id);
            if (!$appointment) {
                throw new \InvalidArgumentException('Appointment not found');
            }

            $allowedStatuses = ['PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED'];

            if (!in_array($appointment->status, $allowedStatuses, true)) {
                throw new \InvalidArgumentException(
                    'Cannot reschedule an appointment with status ' . $appointment->status
                );
            }

            // Customer can only cancel their own appointments
            if ($userRole === 'CUSTOMER' && $appointment->customerId !== $userId) {
                throw new \InvalidArgumentException('Access denied: cannot cancel another customer\'s appointment');
            }

            // Only allow cancelling non-terminal statuses
            $terminalStatuses = ['COMPLETED', 'NO_SHOW', 'CANCELLED'];
            if (in_array($appointment->status, $terminalStatuses, true)) {
                throw new \InvalidArgumentException('Cannot cancel a ' . strtolower($appointment->status) . ' appointment');
            }

            $oldStatus = $appointment->status;
            $oldDate = $appointment->appointmentDate;
            $oldStartTime = $appointment->startTime;

            $appointment->status = 'CANCELLED';
            if ($reason !== null) {
                $appointment->managerNotes = ($appointment->managerNotes ?? '') . "\nCancellation reason: " . $reason;
            }

            $this->appointmentRepo->update($appointment);

            // Record status history
            $history = new AppointmentStatusHistory(
                appointmentId: $id,
                changedBy: $userId,
                oldStatus: $oldStatus,
                newStatus: 'CANCELLED',
                changeReason: 'Appointment cancelled' . ($reason ? ': ' . $reason : ''),
                oldDate: $oldDate,
                newDate: $appointment->appointmentDate,
                oldStartTime: $oldStartTime,
                newStartTime: $appointment->startTime,
            );
            $this->historyRepo->create($history);

            $this->db->commit();

            if ($userRole === 'MANAGER') {
                $this->notify(
                    (int) $appointment->customerId,
                    'Appointment cancelled',
                    'Your appointment was cancelled' . ($reason ? ': ' . $reason : '.'),
                    'appointment',
                    $id
                );
            }
            if ($appointment->assignedUserId !== null) {
                $this->notify(
                    (int) $appointment->assignedUserId,
                    'Appointment cancelled',
                    'An assigned appointment was cancelled' . ($userRole === 'CUSTOMER' ? ' by the customer' : '') . '.',
                    'appointment',
                    $id
                );
            }

            return $appointment;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Mark appointment as completed (Manager or Worker).
     */
    public function complete(int $id, int $userId, string $userRole): Appointment
    {
        $this->db->beginTransaction();

        try {
            $appointment = $this->appointmentRepo->findById($id);
            if (!$appointment) {
                throw new \InvalidArgumentException('Appointment not found');
            }

            $allowedStatuses = ['PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED'];

            if (!in_array($appointment->status, $allowedStatuses, true)) {
                throw new \InvalidArgumentException(
                    'Cannot reschedule an appointment with status ' . $appointment->status
                );
            }

            // Workers can only complete their own assigned appointments
            if ($userRole === 'WORKER' && ($appointment->assignedUserId ?? null) !== $userId) {
                throw new \InvalidArgumentException('Access denied: can only complete your own assigned appointments');
            }

            if ($appointment->status !== 'CONFIRMED') {
                throw new \InvalidArgumentException('Only confirmed appointments can be completed');
            }

            $oldStatus = $appointment->status;
            $oldDate = $appointment->appointmentDate;
            $oldStartTime = $appointment->startTime;

            $appointment->status = 'COMPLETED';

            $this->appointmentRepo->update($appointment);

            // Record status history
            $history = new AppointmentStatusHistory(
                appointmentId: $id,
                changedBy: $userId,
                oldStatus: $oldStatus,
                newStatus: 'COMPLETED',
                changeReason: 'Appointment completed',
                oldDate: $oldDate,
                newDate: $appointment->appointmentDate,
                oldStartTime: $oldStartTime,
                newStartTime: $appointment->startTime,
            );
            $this->historyRepo->create($history);

            $this->db->commit();

            $this->notify(
                (int) $appointment->customerId,
                'Appointment completed',
                'Your appointment has been marked as completed.',
                'appointment',
                $id
            );

            return $appointment;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Record a customer no-show (Manager only).
     */
    public function recordNoShow(int $id, int $managerId): Appointment
    {
        $this->db->beginTransaction();

        try {
            $appointment = $this->appointmentRepo->findById($id);
            if (!$appointment) {
                throw new \InvalidArgumentException('Appointment not found');
            }

            $allowedStatuses = ['PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED'];

            if (!in_array($appointment->status, $allowedStatuses, true)) {
                throw new \InvalidArgumentException(
                    'Cannot reschedule an appointment with status ' . $appointment->status
                );
            }

            if ($appointment->status !== 'CONFIRMED') {
                throw new \InvalidArgumentException('Only confirmed appointments can be marked as no-show');
            }

            $oldStatus = $appointment->status;
            $oldDate = $appointment->appointmentDate;
            $oldStartTime = $appointment->startTime;

            $appointment->status = 'NO_SHOW';

            $this->appointmentRepo->update($appointment);

            // Record status history
            $history = new AppointmentStatusHistory(
                appointmentId: $id,
                changedBy: $managerId,
                oldStatus: $oldStatus,
                newStatus: 'NO_SHOW',
                changeReason: 'Customer no-show recorded',
                oldDate: $oldDate,
                newDate: $appointment->appointmentDate,
                oldStartTime: $oldStartTime,
                newStartTime: $appointment->startTime,
            );
            $this->historyRepo->create($history);

            $this->db->commit();

            $this->notify(
                (int) $appointment->customerId,
                'Appointment marked as no-show',
                'Your appointment was marked as a no-show.',
                'appointment',
                $id
            );

            return $appointment;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Assign a worker to an appointment (Manager only).
     */
    public function assignWorker(int $id, int $workerId, int $managerId): Appointment
    {
        // Resolve the appointment's date first so the date-scoped slot lock
        // can be taken BEFORE opening the transaction (never hold a DB
        // transaction while waiting on a file lock).
        $probe = $this->appointmentRepo->findById($id);
        if (!$probe) {
            throw new \InvalidArgumentException('Appointment not found');
        }

        $lockKey = 'appt-date:' . (string) $probe->appointmentDate;
        $this->slotLock->acquire($lockKey);

        try {
            $this->db->beginTransaction();

            try {
            $appointment = $this->appointmentRepo->findById($id);
            if (!$appointment) {
                throw new \InvalidArgumentException('Appointment not found');
            }

            $allowedStatuses = ['PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED'];

            if (!in_array($appointment->status, $allowedStatuses, true)) {
                throw new \InvalidArgumentException(
                    'Cannot reschedule an appointment with status ' . $appointment->status
                );
            }

            // Target must be an existing, ACTIVE account with the WORKER role.
            if (!$this->isActiveWorker($workerId)) {
                throw new \InvalidArgumentException('Invalid worker assignment');
            }

            // Check worker availability
            if ($this->appointmentRepo->hasConflict(
                $workerId,
                $appointment->appointmentDate,
                $appointment->startTime,
                $appointment->endTime,
                $id
            )) {
                throw new \InvalidArgumentException('The selected worker is not available at this time');
            }

            $oldWorkerId = $appointment->assignedUserId;
            $oldStatus = $appointment->status;
            $oldDate = $appointment->appointmentDate;
            $oldStartTime = $appointment->startTime;

            $appointment->assignedUserId = $workerId;
            $this->appointmentRepo->assignWorker($id, $workerId);

            // Record status history
            $changeReason = $oldWorkerId === null
                ? 'Worker assigned to appointment'
                : 'Worker changed from ID ' . $oldWorkerId . ' to ID ' . $workerId;

            $history = new AppointmentStatusHistory(
                appointmentId: $id,
                changedBy: $managerId,
                oldStatus: $oldStatus,
                newStatus: $appointment->status,
                changeReason: $changeReason,
                oldDate: $oldDate,
                newDate: $appointment->appointmentDate,
                oldStartTime: $oldStartTime,
                newStartTime: $appointment->startTime,
            );
            $this->historyRepo->create($history);

            $this->db->commit();

            $this->notify(
                $workerId,
                'New appointment assigned',
                'You have been assigned to an appointment on ' . $appointment->appointmentDate . '.',
                'appointment',
                $id
            );

            return $this->appointmentRepo->findById($id) ?? $appointment;
            } catch (\Throwable $e) {
                $this->db->rollBack();
                throw $e;
            }
        } finally {
            $this->slotLock->release($lockKey);
        }
    }

    /**
     * Get appointment status history.
     */
    public function getHistory(int $appointmentId): array
    {
        return $this->historyRepo->findByAppointment($appointmentId);
    }

    /**
     * Check availability for a time slot.
     */
    public function checkAvailability(
        string $date,
        string $startTime,
        string $endTime,
        ?int $workerId = null,
        ?int $excludeAppointmentId = null
    ): array {
        $available = true;
        $conflictReason = null;

        if ($workerId !== null) {
            if ($this->appointmentRepo->hasConflict(
                $workerId,
                $date,
                $startTime,
                $endTime,
                $excludeAppointmentId
            )) {
                $available = false;
                $conflictReason = 'The selected worker is already booked at this time';
            }
        } else {
            if ($this->appointmentRepo->hasWorkshopConflict(
                $date,
                $startTime,
                $endTime,
                $excludeAppointmentId
            )) {
                $available = false;
                $conflictReason = 'The requested time slot is not available';
            }
        }

        return [
            'available' => $available,
            'reason' => $conflictReason,
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'worker_id' => $workerId,
        ];
    }

    /**
     * Count appointments by status for dashboard.
     */
    public function getDashboardCounts(?int $customerId = null, ?int $workerId = null): array
    {
        return $this->appointmentRepo->countByStatus($customerId, $workerId);
    }

    /**
     * Get today's appointments.
     */
    public function getToday(?int $workerId = null): array
    {
        return $this->appointmentRepo->getToday($workerId);
    }

    /**
     * Check whether a user is an active customer.
     */
    private function isActiveCustomer(int $customerId): bool
    {
        if ($customerId <= 0) {
            return false;
        }

        $customer = $this->db->fetchAssociative(
            'SELECT user_id FROM users
             WHERE user_id = ?
             AND role = ?
             AND account_status = ?',
            [$customerId, 'CUSTOMER', 'ACTIVE']
        );

        return $customer !== false;
    }

    /**
     * Check whether a user is an active worker.
     */
    private function isActiveWorker(int $workerId): bool
    {
        if ($workerId <= 0) {
            return false;
        }

        $worker = $this->db->fetchAssociative(
            'SELECT user_id FROM users
             WHERE user_id = ?
             AND role = ?
             AND account_status = ?',
            [$workerId, 'WORKER', 'ACTIVE']
        );

        return $worker !== false;
    }

    /**
     * Best-effort notification dispatch. Never breaks the business operation.
     */
    private function notify(int $userId, string $title, string $message, ?string $type = null, ?int $referenceId = null): void
    {
        try {
            $this->notifications ??= new NotificationService();
            $this->notifications->notify($userId, $title, $message, $type);
        } catch (\Throwable $e) {
            error_log('Notification dispatch failed: ' . $e->getMessage());
        }
    }
}
