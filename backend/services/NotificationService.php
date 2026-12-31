<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\NotificationRepository;

class NotificationService
{
    private NotificationRepository $repo;

    public function __construct()
    {
        $this->repo = new NotificationRepository();
    }

    /**
     * Create an in-app notification for a user.
     * Never throws — notification failures must not break business operations.
     */
    public function notify(int $userId, string $title, string $message, ?string $type = null): void
    {
        try {
            $title = mb_substr(trim($title), 0, 150);
            $message = trim($message);
            if ($userId <= 0 || $title === '' || $message === '') {
                return;
            }
            $this->repo->create($userId, $title, $message, $type);
        } catch (\Throwable $e) {
            error_log('Notification failed: ' . $e->getMessage());
        }
    }

    public function listForUser(int $userId, int $limit = 50): array
    {
        return $this->repo->findForUser($userId, $limit);
    }

    public function markRead(int $notificationId, int $userId): bool
    {
        return $this->repo->markRead($notificationId, $userId);
    }

    public function markAllRead(int $userId): int
    {
        return $this->repo->markAllRead($userId);
    }
}
