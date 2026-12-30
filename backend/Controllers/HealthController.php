<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;

/**
 * Health check endpoint for Render Web Service monitoring.
 */
class HealthController extends Controller
{
    public function check(): void
    {
        try {
            Database::getConnection()->fetchOne('SELECT 1');
            $this->response->success([
                'status' => 'ok',
                'database' => 'connected',
            ], 'Service healthy');
        } catch (\Throwable $e) {
            error_log('CraftFlow health check failed: ' . $e->getMessage());
            $this->response->error('Service unhealthy', 503);
        }
    }
}
