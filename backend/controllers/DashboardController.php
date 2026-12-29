<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Core\Database;
use Doctrine\DBAL\Exception as DBALException;

/**
 * Dashboard Controller
 *
 * Provides role-based dashboard statistics.
 */
class DashboardController extends Controller
{
    public function customer(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['CUSTOMER'])) {
            $this->response->error('Customer dashboard only', Response::FORBIDDEN);
            return;
        }

        $userId = $this->getUserId();

        try {
            $conn = Database::getConnection();

            // Appointment counts by status
            $stats = [];
            $statuses = ['PENDING', 'CONFIRMED', 'COMPLETED', 'CANCELLED', 'NO_SHOW', 'REJECTED', 'RESCHEDULE_REQUESTED'];
            foreach ($statuses as $status) {
                $row = $conn->fetchAssociative(
                    'SELECT COUNT(*) as cnt FROM appointments WHERE customer_id = ? AND status = ?',
                    [$userId, $status]
                );
                $stats[strtolower($status)] = (int) ($row['cnt'] ?? 0);
            }

            // Next upcoming appointment
            $next = $conn->fetchAssociative(
                'SELECT a.*, s.service_name FROM appointments a
                 JOIN services s ON a.service_id = s.service_id
                 WHERE a.customer_id = ? AND a.status IN (?, ?)
                 AND a.appointment_date >= CURDATE()
                 ORDER BY a.appointment_date ASC, a.start_time ASC
                 LIMIT 1',
                [$userId, 'PENDING', 'CONFIRMED']
            );

            $this->response->success([
                'appointment_stats' => $stats,
                'next_appointment' => $next,
            ], 'Customer dashboard data retrieved');
        } catch (DBALException $e) {
            $this->response->error('Failed to load dashboard', Response::INTERNAL_SERVER_ERROR);
        }
    }

    public function manager(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error('Manager dashboard only', Response::FORBIDDEN);
            return;
        }

        try {
            $conn = Database::getConnection();

            // Overall appointment counts
            $stats = [];
            $statuses = ['PENDING', 'CONFIRMED', 'COMPLETED', 'CANCELLED', 'NO_SHOW', 'REJECTED', 'RESCHEDULE_REQUESTED'];
            foreach ($statuses as $status) {
                $row = $conn->fetchAssociative(
                    'SELECT COUNT(*) as cnt FROM appointments WHERE status = ?',
                    [$status]
                );
                $stats[strtolower($status)] = (int) ($row['cnt'] ?? 0);
            }

            // Order counts by status
            $orderStats = [];
            $orderStatuses = ['pending', 'in_progress', 'completed'];
            foreach ($orderStatuses as $status) {
                $row = $conn->fetchAssociative(
                    'SELECT COUNT(*) as cnt FROM orders WHERE order_status = ?',
                    [$status]
                );
                $orderStats[$status] = (int) ($row['cnt'] ?? 0);
            }
            $orderStats['total'] = (int) $conn->fetchOne('SELECT COUNT(*) FROM orders');

            // User counts by role
            $userStats = [];
            $userStats['customers'] = (int) $conn->fetchOne(
                'SELECT COUNT(*) FROM users WHERE role = ?',
                ['CUSTOMER']
            );
            $userStats['workers'] = (int) $conn->fetchOne(
                'SELECT COUNT(*) FROM users WHERE role = ? AND account_status = ?',
                ['WORKER', 'ACTIVE']
            );

            // Today's appointments
            $today = $conn->fetchAllAssociative(
                'SELECT a.*, u.full_name as customer_name, s.service_name
                 FROM appointments a
                 JOIN users u ON a.customer_id = u.user_id
                 JOIN services s ON a.service_id = s.service_id
                 WHERE a.appointment_date = CURDATE()
                 ORDER BY a.start_time ASC'
            );

            // Pending requests needing manager review
            $pending = $conn->fetchAllAssociative(
                'SELECT a.*, u.full_name as customer_name, s.service_name
                 FROM appointments a
                 JOIN users u ON a.customer_id = u.user_id
                 JOIN services s ON a.service_id = s.service_id
                 WHERE a.status = ?
                 ORDER BY a.appointment_date ASC, a.start_time ASC',
                ['PENDING']
            );

            // Low stock materials
            $lowStock = $conn->fetchAllAssociative(
                'SELECT * FROM materials WHERE quantity_available <= minimum_stock_level'
            );

            $this->response->success([
                'appointment_stats' => $stats,
                'order_stats' => $orderStats,
                'user_stats' => $userStats,
                'today_appointments' => array_map(fn($a) => $a, $today),
                'pending_requests' => array_map(fn($a) => $a, $pending),
                'low_stock_alerts' => array_map(fn($m) => $m, $lowStock),
            ], 'Manager dashboard data retrieved');
        } catch (DBALException $e) {
            $this->response->error('Failed to load dashboard', Response::INTERNAL_SERVER_ERROR);
        }
    }

    public function worker(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['WORKER'])) {
            $this->response->error('Worker dashboard only', Response::FORBIDDEN);
            return;
        }

        $userId = $this->getUserId();

        try {
            $conn = Database::getConnection();

            // Worker's assigned appointments
            $today = $conn->fetchAllAssociative(
                'SELECT a.*, u.full_name as customer_name, s.service_name
                 FROM appointments a
                 JOIN users u ON a.customer_id = u.user_id
                 JOIN services s ON a.service_id = s.service_id
                 WHERE a.assigned_user_id = ? AND a.appointment_date = CURDATE()
                 ORDER BY a.start_time ASC',
                [$userId]
            );

            $upcoming = $conn->fetchAllAssociative(
                'SELECT a.*, u.full_name as customer_name, s.service_name
                 FROM appointments a
                 JOIN users u ON a.customer_id = u.user_id
                 JOIN services s ON a.service_id = s.service_id
                 WHERE a.assigned_user_id = ?
                 AND a.appointment_date > CURDATE()
                 AND a.status = ?
                 ORDER BY a.appointment_date ASC, a.start_time ASC',
                [$userId, 'CONFIRMED']
            );

            $completed = $conn->fetchAssociative(
                'SELECT COUNT(*) as cnt FROM appointments WHERE assigned_user_id = ? AND status = ?',
                [$userId, 'COMPLETED']
            );

            $this->response->success([
                'today_appointments' => array_map(fn($a) => $a, $today),
                'upcoming_appointments' => array_map(fn($a) => $a, $upcoming),
                'completed_count' => (int) ($completed['cnt'] ?? 0),
            ], 'Worker dashboard data retrieved');
        } catch (DBALException $e) {
            $this->response->error('Failed to load dashboard', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
