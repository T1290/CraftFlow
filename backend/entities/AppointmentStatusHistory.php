<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * AppointmentStatusHistory entity - preserves appointment status and scheduling change history.
 */
class AppointmentStatusHistory
{
    public ?int $id = null;
    public int $appointmentId;
    public ?int $changedBy = null;
    public ?string $oldStatus;
    public string $newStatus;
    public ?string $changeReason = null;
    public ?string $oldDate = null;
    public ?string $newDate = null;
    public ?string $oldStartTime = null;
    public ?string $newStartTime = null;
    public ?string $createdAt = null;

    public function __construct(
        int $appointmentId,
        ?string $oldStatus,
        string $newStatus,
        ?int $changedBy = null,
        ?string $changeReason = null,
        ?string $oldDate = null,
        ?string $newDate = null,
        ?string $oldStartTime = null,
        ?string $newStartTime = null
    ) {
        $this->appointmentId = $appointmentId;
        $this->oldStatus = $oldStatus;
        $this->newStatus = $newStatus;
        $this->changedBy = $changedBy;
        $this->changeReason = $changeReason;
        $this->oldDate = $oldDate;
        $this->newDate = $newDate;
        $this->oldStartTime = $oldStartTime;
        $this->newStartTime = $newStartTime;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'appointment_id' => $this->appointmentId,
            'changed_by' => $this->changedBy,
            'old_status' => $this->oldStatus,
            'new_status' => $this->newStatus,
            'change_reason' => $this->changeReason,
            'old_date' => $this->oldDate,
            'new_date' => $this->newDate,
            'old_start_time' => $this->oldStartTime,
            'new_start_time' => $this->newStartTime,
            'created_at' => $this->createdAt,
        ];
    }

    public static function fromArray(array $data): self
    {
        $history = new self(
            (int) $data['appointment_id'],
            $data['old_status'],
            $data['new_status'],
            $data['changed_by'] ?? null,
            $data['change_reason'] ?? null,
            $data['old_date'] ?? null,
            $data['new_date'] ?? null,
            $data['old_start_time'] ?? null,
            $data['new_start_time'] ?? null
        );
        $history->id = $data['id'] ?? null;
        $history->createdAt = $data['created_at'] ?? null;
        return $history;
    }
}
