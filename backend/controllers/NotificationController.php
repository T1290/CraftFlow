<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\NotificationService;
use Throwable;

class NotificationController extends Controller
{
    private NotificationService $service;

    public function __construct($app, $request, $response, ?array $user = null)
    {
        parent::__construct($app, $request, $response, $user);
        $this->service = new NotificationService();
    }

    /**
     * GET /api/notifications — current user's notifications + unread count.
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        try {
            $limit = filter_var($this->input('limit', 50), FILTER_VALIDATE_INT) ?: 50;
            $data = $this->service->listForUser($this->getUserId(), $limit);
            $this->response->success($data, 'Notifications retrieved');
        } catch (Throwable $e) {
            error_log('Notification list error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve notifications', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * POST /api/notifications/{id}/read — mark one as read (own only).
     */
    public function markRead(string $id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $notificationId = filter_var($id, FILTER_VALIDATE_INT);
        if ($notificationId === false || $notificationId <= 0) {
            $this->response->error('Invalid notification ID', Response::BAD_REQUEST);
            return;
        }

        try {
            $ok = $this->service->markRead($notificationId, $this->getUserId());
            if (!$ok) {
                $this->response->error('Notification not found', Response::NOT_FOUND);
                return;
            }
            $this->response->success(null, 'Notification marked as read');
        } catch (Throwable $e) {
            error_log('Notification mark-read error: ' . $e->getMessage());
            $this->response->error('Unable to update notification', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * POST /api/notifications/read-all — mark all of the user's notifications read.
     */
    public function markAllRead(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        try {
            $count = $this->service->markAllRead($this->getUserId());
            $this->response->success(['marked' => $count], 'Notifications marked as read');
        } catch (Throwable $e) {
            error_log('Notification mark-all-read error: ' . $e->getMessage());
            $this->response->error('Unable to update notifications', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
