<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Entities\Service;
use Doctrine\DBAL\Connection;

class ServiceRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function create(Service $service): int
    {
        $this->db->executeStatement(
            "INSERT INTO services (service_name, description, duration_minutes, is_active)
             VALUES (?, ?, ?, ?)",
            [$service->name, $service->description, $service->durationMinutes, $service->isActive ? 1 : 0]
        );

        return (int) $this->db->lastInsertId('services_service_id_seq');
    }

    public function findById(int $id): ?Service
    {
        $row = $this->db->fetchAssociative("SELECT * FROM services WHERE service_id = ?", [$id]);
        if (!$row) {
            return null;
        }
        return Service::fromArray($row);
    }

    public function findAll(?bool $activeOnly = null): array
    {
        $sql = "SELECT * FROM services";
        $params = [];

        if ($activeOnly !== null) {
            $sql .= " WHERE is_active = ?";
            $params[] = $activeOnly ? 1 : 0;
        }

        $sql .= " ORDER BY service_name ASC";

        $rows = $this->db->fetchAllAssociative($sql, $params);
        return array_map(fn(array $row): Service => Service::fromArray($row), $rows);
    }

    public function update(Service $service): bool
    {
        $result = $this->db->executeStatement(
            "UPDATE services SET service_name = ?, description = ?, duration_minutes = ?, is_active = ? WHERE service_id = ?",
            [$service->name, $service->description, $service->durationMinutes, $service->isActive ? 1 : 0, $service->id]
        );
        return $result > 0;
    }
    public function hasAppointments(int $id): bool
{
    $count = $this->db->fetchOne(
        "SELECT COUNT(*) FROM appointments WHERE service_id = ?",
        [$id]
    );

    return (int) $count > 0;
}

    public function delete(int $id): bool
    {
        $result = $this->db->executeStatement("DELETE FROM services WHERE service_id = ?", [$id]);
        return $result > 0;
    }
}
