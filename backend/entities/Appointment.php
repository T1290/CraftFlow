<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Appointment entity - represents a customer consultation appointment.
 */
class Appointment
{
    public ?int $id = null;
    public int $customerId;
    public int $serviceId;
    public ?int $assignedUserId = null;
    public int $createdBy;
    public string $creationSource; // 'CUSTOMER' or 'MANAGER'
    public string $appointmentDate; // YYYY-MM-DD
    public string $startTime; // HH:MM:SS
    public string $endTime; // HH:MM:SS
    public string $purpose;
    public ?string $description = null;
    public string $status = 'PENDING'; // PENDING, CONFIRMED, REJECTED, RESCHEDULE_REQUESTED, CANCELLED, COMPLETED, NO_SHOW
    public ?string $managerNotes = null;
    public ?string $createdAt = null;
    public ?string $updatedAt = null;

    public function __construct(
        int $customerId,
        int $serviceId,
        int $createdBy,
        string $creationSource,
        string $appointmentDate,
        string $startTime,
        string $endTime,
        string $purpose,
        ?int $assignedUserId = null,
        ?string $description = null,
        string $status = 'PENDING',
        ?string $managerNotes = null
    ) {
        $this->customerId = $customerId;
        $this->serviceId = $serviceId;
        $this->createdBy = $createdBy;
        $this->creationSource = $creationSource;
        $this->appointmentDate = $appointmentDate;
        $this->startTime = $startTime;
        $this->endTime = $endTime;
        $this->purpose = $purpose;
        $this->assignedUserId = $assignedUserId;
        $this->description = $description;
        $this->status = $status;
        $this->managerNotes = $managerNotes;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customerId,
            'service_id' => $this->serviceId,
            'assigned_user_id' => $this->assignedUserId,
            'created_by' => $this->createdBy,
            'creation_source' => $this->creationSource,
            'appointment_date' => $this->appointmentDate,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'purpose' => $this->purpose,
            'description' => $this->description,
            'status' => $this->status,
            'manager_notes' => $this->managerNotes,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    public static function fromArray(array $data): self
    {
        $appointment = new self(
            (int) $data['customer_id'],
            (int) $data['service_id'],
            (int) $data['created_by'],
            $data['creation_source'],
            $data['appointment_date'],
            $data['start_time'],
            $data['end_time'],
            $data['purpose'],
            $data['assigned_user_id'] ?? null,
            $data['description'] ?? null,
            $data['status'] ?? 'PENDING',
            $data['manager_notes'] ?? null
        );
        $appointment->id = $data['id'] ?? null;
        $appointment->createdAt = $data['created_at'] ?? null;
        $appointment->updatedAt = $data['updated_at'] ?? null;
        return $appointment;
    }
}
