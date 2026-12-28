<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class AuditLogService
{
    /**
     * Record an auditable system action.
     */
    public function record(
        int $userId,
        string $action,
        string $entityType,
        int $entityId
    ): void {
        $db = Database::getConnection();

        $db->executeStatement(
            'INSERT INTO audit_logs (
                user_id,
                action,
                entity_type,
                entity_id,
                ip_address,
                user_agent
            ) VALUES (?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $action,
                $entityType,
                $entityId,
                $_SERVER['REMOTE_ADDR'] ?? null,
                $_SERVER['HTTP_USER_AGENT'] ?? null,
            ]
        );
    }
}