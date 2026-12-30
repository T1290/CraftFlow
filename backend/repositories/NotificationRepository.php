<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use Doctrine\DBAL\Connection;

class NotificationRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function create(int $userId, string $title, string $message, ?string $type = null): int
    {
        $this->db->executeStatement(
            'INSERT INTO notifications (user_id, title, message, notification_type)
             VALUES (?, ?, ?, ?)',
            [$userId, $title, $message, $type]
        );

        return (int) $this->db->lastInsertId('notifications_notification_id_seq');
    }

    /**
     * Latest notifications for a user plus the unread count.
     */
    public function findForUser(int $userId, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));

        $rows = $this->db->fetchAllAssociative(
            'SELECT notification_id, title, message, notification_type, is_read, created_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY created_at DESC, notification_id DESC
             LIMIT ' . $limit,
            [$userId]
        );

        $unread = (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0',
            [$userId]
        );

        return ['items' => $rows, 'unread_count' => $unread];
    }

    /**
     * Mark one notification read — only when it belongs to the user.
     */
    public function markRead(int $notificationId, int $userId): bool
    {
        return $this->db->executeStatement(
            'UPDATE notifications SET is_read = 1
             WHERE notification_id = ? AND user_id = ?',
            [$notificationId, $userId]
        ) > 0;
    }

    public function markAllRead(int $userId): int
    {
        return $this->db->executeStatement(
            'UPDATE notifications SET is_read = 1
             WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
    }
}
