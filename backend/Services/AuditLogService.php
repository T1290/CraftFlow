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

    /**
     * Retrieve audit log entries for the manager audit viewer.
     * Actor identity is joined from users; internal fields
     * (ip_address, user_agent) are intentionally not exposed.
     */
    public function getLogs(array $filters = []): array
    {
        $db = Database::getConnection();

        $sql = '
            SELECT
                a.id,
                a.user_id,
                u.full_name AS actor_name,
                u.username AS actor_username,
                a.action,
                a.entity_type,
                a.entity_id,
                a.old_values,
                a.new_values,
                a.created_at
            FROM audit_logs a
            LEFT JOIN users u ON u.user_id = a.user_id
            WHERE 1 = 1
        ';
        $params = [];

        if (!empty($filters['action'])) {
            $sql .= ' AND a.action = ?';
            $params[] = strtoupper((string) $filters['action']);
        }
        if (!empty($filters['entity_type'])) {
            $sql .= ' AND a.entity_type = ?';
            $params[] = strtolower((string) $filters['entity_type']);
        }
        if (!empty($filters['user_id'])) {
            $sql .= ' AND a.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['from'])) {
            $sql .= ' AND a.created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $sql .= ' AND a.created_at <= ?';
            $params[] = $filters['to'] . ' 23:59:59';
        }
        if (!empty($filters['search'])) {
            $sql .= ' AND (u.full_name LIKE ? OR u.username LIKE ? OR a.entity_type LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $limit = isset($filters['limit']) ? max(1, min(500, (int) $filters['limit'])) : 100;
        $offset = isset($filters['offset']) ? max(0, (int) $filters['offset']) : 0;

        $sql .= ' ORDER BY a.created_at DESC, a.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;

        return $db->fetchAllAssociative($sql, $params);
    }
}