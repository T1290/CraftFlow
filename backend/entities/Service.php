<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Service entity - represents an available workshop service.
 */
class Service
{
    public ?int $id = null;
    public string $name;
    public ?string $description = null;
    public int $durationMinutes = 60;
    public bool $isActive = true;
    public ?string $createdAt = null;

    public function __construct(
        string $name,
        int $durationMinutes = 60,
        ?string $description = null,
        bool $isActive = true
    ) {
        $this->name = $name;
        $this->durationMinutes = $durationMinutes;
        $this->description = $description;
        $this->isActive = $isActive;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'service_name' => $this->name,
            'description' => $this->description,
            'duration_minutes' => $this->durationMinutes,
            'is_active' => $this->isActive ? 1 : 0,
            'created_at' => $this->createdAt,
        ];
    }

    public static function fromArray(array $data): self
    {
        $service = new self(
            name: $data['service_name'],
            durationMinutes: (int) ($data['duration_minutes'] ?? 60),
            description: $data['description'] ?? null,
            isActive: (bool) ($data['is_active'] ?? true)
        );

        $service->id = isset($data['service_id'])
            ? (int) $data['service_id']
            : (isset($data['id']) ? (int) $data['id'] : null);

        $service->createdAt = $data['created_at'] ?? null;

        return $service;
    }
}
