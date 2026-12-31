<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Service;
use App\Repositories\ServiceRepository;

/**
 * Service Service
 *
 * Business logic for managing workshop services.
 */
class ServiceService
{
    private ServiceRepository $repo;

    public function __construct()
    {
        $this->repo = new ServiceRepository();
    }

    public function getAll(?bool $activeOnly = true): array
    {
        return $this->repo->findAll($activeOnly);
    }

    public function getById(int $id): ?Service
    {
        return $this->repo->findById($id);
    }
    public function hasAppointments(int $id): bool
{
    return $this->repo->hasAppointments($id);
}
    public function create(array $data): Service
    {
        $service = new Service(
            name: $data['service_name'],
            durationMinutes: (int) ($data['duration_minutes'] ?? 60),
            description: $data['description'] ?? null,
            isActive: $this->normalizeActiveStatus($data['is_active'] ?? true)
        );

        $service->id = $this->repo->create($service);

        return $service;
    }

    public function update(int $id, array $data): ?Service
    {
        $service = $this->repo->findById($id);

        if (!$service) {
            return null;
        }

        if (array_key_exists('service_name', $data)) {
            $service->name = $data['service_name'];
        }

        if (array_key_exists('description', $data)) {
            $service->description = $data['description'];
        }

        if (array_key_exists('duration_minutes', $data)) {
            $service->durationMinutes = (int) $data['duration_minutes'];
        }

        if (array_key_exists('is_active', $data)) {
            $service->isActive = $this->normalizeActiveStatus($data['is_active']);
        }

        $this->repo->update($service);

        // Return the existing service even when no database values changed.
        return $this->repo->findById($id);
    }

    private function normalizeActiveStatus(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (in_array($value, [1, '1', 'true'], true)) {
            return true;
        }

        if (in_array($value, [0, '0', 'false'], true)) {
            return false;
        }

        throw new \InvalidArgumentException('Invalid service active status');
    }

    public function delete(int $id): bool
    {
        return $this->repo->delete($id);
    }
}
