<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use Throwable;

class CustomerController extends Controller
{
    /**
     * GET /api/customers — manager only. Customer directory with order aggregates.
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }
        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error('Only managers can view the customer directory', Response::FORBIDDEN);
            return;
        }

        try {
            $conn = Database::getConnection();

            $search = $this->input('search');
            $sql = '
                SELECT
                    u.user_id,
                    u.full_name,
                    u.username,
                    u.email,
                    u.phone_number,
                    u.account_status,
                    u.email_verified,
                    u.created_at,
                    COALESCE(o.order_count, 0) AS order_count,
                    COALESCE(o.total_spent, 0) AS total_spent,
                    o.last_order_at
                FROM users u
                LEFT JOIN (
                    SELECT
                        customer_id,
                        COUNT(*) AS order_count,
                        COALESCE(SUM(total_paid), 0) AS total_spent,
                        MAX(created_at) AS last_order_at
                    FROM orders o2
                    LEFT JOIN (
                        SELECT order_id, SUM(amount) AS total_paid
                        FROM payments GROUP BY order_id
                    ) p ON p.order_id = o2.order_id
                    GROUP BY customer_id
                ) o ON o.customer_id = u.user_id
                WHERE u.role = ?
            ';
            $params = ['CUSTOMER'];

            if (is_string($search) && trim($search) !== '') {
                $sql .= ' AND (u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.phone_number LIKE ?)';
                $like = '%' . trim($search) . '%';
                array_push($params, $like, $like, $like, $like);
            }

            $sql .= ' ORDER BY u.full_name ASC LIMIT 500';

            $customers = $conn->fetchAllAssociative($sql, $params);

            $this->response->success($customers, 'Customers retrieved');
        } catch (Throwable $e) {
            error_log('Customer listing error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve customers', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
