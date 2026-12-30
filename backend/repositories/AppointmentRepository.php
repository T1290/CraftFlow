<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Entities\Appointment;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

class AppointmentRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Create a new appointment.
     */
    public function create(Appointment $appointment): int
    {
        $this->db->executeStatement(
            "INSERT INTO appointments (
                customer_id, service_id, assigned_user_id, created_by, creation_source,
                appointment_date, start_time, end_time, purpose, description, status, manager_notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $appointment->customerId,
                $appointment->serviceId,
                $appointment->assignedUserId,
                $appointment->createdBy,
                $appointment->creationSource,
                $appointment->appointmentDate,
                $appointment->startTime,
                $appointment->endTime,
                $appointment->purpose,
                $appointment->description,
                $appointment->status,
                $appointment->managerNotes,
            ]
        );

        return (int) $this->db->lastInsertId('appointments_id_seq');
    }

    /**
     * Find appointment by ID.
     */
    public function findById(int $id): ?Appointment
    {
        $row = $this->db->fetchAssociative(
            "SELECT * FROM appointments WHERE id = ?",
            [$id]
        );

        if (!$row) {
            return null;
        }

        return Appointment::fromArray($row);
    }

    /**
     * Find appointments by customer ID.
     */
    public function findByCustomer(int $customerId): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT * FROM appointments WHERE customer_id = ? ORDER BY appointment_date DESC, start_time DESC",
            [$customerId]
        );

        return array_map(fn(array $row): Appointment => Appointment::fromArray($row), $rows);
    }

    /**
     * Find appointments by worker ID.
     */
    public function findByWorker(int $workerId): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT * FROM appointments WHERE assigned_user_id = ? ORDER BY appointment_date ASC, start_time ASC",
            [$workerId]
        );

        return array_map(fn(array $row): Appointment => Appointment::fromArray($row), $rows);
    }

    /**
     * Find all appointments with optional filters.
     */
    public function findAll(?string $status = null, ?string $date = null, ?int $customerId = null, ?int $workerId = null): array
    {
        $sql = "SELECT * FROM appointments WHERE 1=1";
        $params = [];

        if ($status !== null) {
            $sql .= " AND status = ?";
            $params[] = $status;
        }
        if ($date !== null) {
            $sql .= " AND appointment_date = ?";
            $params[] = $date;
        }
        if ($customerId !== null) {
            $sql .= " AND customer_id = ?";
            $params[] = $customerId;
        }
        if ($workerId !== null) {
            $sql .= " AND assigned_user_id = ?";
            $params[] = $workerId;
        }

        $sql .= " ORDER BY appointment_date ASC, start_time ASC";

        $rows = $this->db->fetchAllAssociative($sql, $params);
        return array_map(fn(array $row): Appointment => Appointment::fromArray($row), $rows);
    }

    /**
     * Update an appointment.
     */
    public function update(Appointment $appointment): bool
    {
        $result = $this->db->executeStatement(
            "UPDATE appointments SET
                customer_id = ?, service_id = ?, assigned_user_id = ?, created_by = ?, creation_source = ?,
                appointment_date = ?, start_time = ?, end_time = ?, purpose = ?, description = ?,
                status = ?, manager_notes = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?",
            [
                $appointment->customerId,
                $appointment->serviceId,
                $appointment->assignedUserId,
                $appointment->createdBy,
                $appointment->creationSource,
                $appointment->appointmentDate,
                $appointment->startTime,
                $appointment->endTime,
                $appointment->purpose,
                $appointment->description,
                $appointment->status,
                $appointment->managerNotes,
                $appointment->id,
            ]
        );

        return $result > 0;
    }

    /**
     * Update only the status of an appointment.
     */
    public function updateStatus(int $id, string $status, ?string $managerNotes = null): bool
    {
        $sql = "UPDATE appointments SET status = ?, updated_at = CURRENT_TIMESTAMP";
        $params = [$status];

        if ($managerNotes !== null) {
            $sql .= ", manager_notes = ?";
            $params[] = $managerNotes;
        }

        $sql .= " WHERE id = ?";
        $params[] = $id;

        $result = $this->db->executeStatement($sql, $params);
        return $result > 0;
    }

    /**
     * Reschedule an appointment (update date and/or time).
     */
    public function reschedule(int $id, string $appointmentDate, string $startTime, string $endTime): bool
    {
        $result = $this->db->executeStatement(
            "UPDATE appointments SET
                appointment_date = ?, start_time = ?, end_time = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?",
            [$appointmentDate, $startTime, $endTime, $id]
        );

        return $result > 0;
    }

    /**
     * Assign a worker to an appointment.
     */
    public function assignWorker(int $id, ?int $workerId): bool
    {
        $result = $this->db->executeStatement(
            "UPDATE appointments SET assigned_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
            [$workerId, $id]
        );

        return $result > 0;
    }

    /**
     * Check for conflicting appointments for a worker on a given date/time range.
     * Returns true if a conflict exists.
     */
    public function hasConflict(
        int $workerId,
        string $appointmentDate,
        string $startTime,
        string $endTime,
        ?int $excludeAppointmentId = null
    ): bool {
        $sql = "SELECT COUNT(*) as cnt FROM appointments
            WHERE assigned_user_id = ?
            AND appointment_date = ?
            AND status IN ('PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED')
            AND start_time < ?
            AND end_time > ?";

        $params = [$workerId, $appointmentDate, $endTime, $startTime];

        if ($excludeAppointmentId !== null) {
            $sql .= " AND id != ?";
            $params[] = $excludeAppointmentId;
        }

        $row = $this->db->fetchAssociative($sql, $params);
        return (int) ($row['cnt'] ?? 0) > 0;
    }

    /**
     * Check if any appointment (regardless of worker) conflicts at a given time slot (workshop-wide).
     */
    public function hasWorkshopConflict(
        string $appointmentDate,
        string $startTime,
        string $endTime,
        ?int $excludeAppointmentId = null
    ): bool {
        $sql = "SELECT COUNT(*) as cnt FROM appointments
            WHERE appointment_date = ?
            AND status IN ('PENDING', 'CONFIRMED', 'RESCHEDULE_REQUESTED')
            AND start_time < ?
            AND end_time > ?";

        $params = [$appointmentDate, $endTime, $startTime];

        if ($excludeAppointmentId !== null) {
            $sql .= " AND id != ?";
            $params[] = $excludeAppointmentId;
        }

        $row = $this->db->fetchAssociative($sql, $params);
        return (int) ($row['cnt'] ?? 0) > 0;
    }

    /**
     * Count appointments by status for dashboard.
     */
    public function countByStatus(?int $customerId = null, ?int $workerId = null): array
    {
        $sql = "SELECT status, COUNT(*) as cnt FROM appointments WHERE 1=1";
        $params = [];

        if ($customerId !== null) {
            $sql .= " AND customer_id = ?";
            $params[] = $customerId;
        }
        if ($workerId !== null) {
            $sql .= " AND assigned_user_id = ?";
            $params[] = $workerId;
        }

        $sql .= " GROUP BY status";

        $rows = $this->db->fetchAllAssociative($sql, $params);
        $result = [];
        foreach ($rows as $row) {
            $result[$row['status']] = (int) $row['cnt'];
        }
        return $result;
    }

    /**
     * Get today's appointments.
     */
    public function getToday(?int $workerId = null): array
    {
        $sql = "SELECT * FROM appointments WHERE appointment_date = CURRENT_DATE";
        $params = [];

        if ($workerId !== null) {
            $sql .= " AND assigned_user_id = ?";
            $params[] = $workerId;
        }

        $sql .= " ORDER BY start_time ASC";

        $rows = $this->db->fetchAllAssociative($sql, $params);
        return array_map(fn(array $row): Appointment => Appointment::fromArray($row), $rows);
    }

    /**
     * Delete an appointment (soft delete via status is preferred; this is hard delete).
     */
    public function delete(int $id): bool
    {
        $result = $this->db->executeStatement("DELETE FROM appointments WHERE id = ?", [$id]);
        return $result > 0;
    }
}
