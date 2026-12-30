<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Entities\AppointmentStatusHistory;
use Doctrine\DBAL\Connection;

class AppointmentStatusHistoryRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function create(AppointmentStatusHistory $history): int
    {
        $this->db->executeStatement(
            "INSERT INTO appointment_status_history (
                appointment_id, changed_by, old_status, new_status, change_reason,
                old_date, new_date, old_start_time, new_start_time
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $history->appointmentId,
                $history->changedBy,
                $history->oldStatus,
                $history->newStatus,
                $history->changeReason,
                $history->oldDate,
                $history->newDate,
                $history->oldStartTime,
                $history->newStartTime,
            ]
        );

        return (int) $this->db->lastInsertId('appointment_status_history_id_seq');
    }

    public function findByAppointment(int $appointmentId): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT * FROM appointment_status_history WHERE appointment_id = ? ORDER BY created_at ASC",
            [$appointmentId]
        );

        return array_map(fn(array $row): AppointmentStatusHistory => AppointmentStatusHistory::fromArray($row), $rows);
    }
}
