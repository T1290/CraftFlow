<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Service;
use App\Repositories\ServiceRepository;

/**
 * Service Service
 *
 * Business logic for managing workshop services (consultation, measurement, etc.).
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

    public function create(array $data): Service
    {
        $service = new Service(
            name: $data['service_name'],
            durationMinutes: (int) ($data['duration_minutes'] ?? 60),
            description: $data['description'] ?? null,
            isActive: $data['is_active'] ?? true,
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

        if (isset($data['service_name'])) {
            $service->name = $data['service_name'];
        }
        if (isset($data['description'])) {
            $service->description = $data['description'];
        }
        if (isset($data['duration_minutes'])) {
            $service->durationMinutes = (int) $data['duration_minutes'];
        }
        if (isset($data['is_active'])) {
            $service->isActive = (bool) $data['is_active'];
        }

        $this->repo->update($service);
        return $service;
    }

    public function delete(int $id): bool
    {
        return $this->repo->delete($id);
    }
}
