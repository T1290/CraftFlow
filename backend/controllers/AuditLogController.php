<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\AuditLogService;
use Throwable;

class AuditLogController extends Controller
{
    private AuditLogService $service;

    public function __construct($app, $request, $response, ?array $user = null)
    {
        parent::__construct($app, $request, $response, $user);
        $this->service = new AuditLogService();
    }

    /**
     * GET /api/audit-logs — manager only.
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }
        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error('Only managers can view audit logs', Response::FORBIDDEN);
            return;
        }

        try {
            $filters = [];
            foreach (['action', 'entity_type', 'user_id', 'from', 'to', 'search', 'limit', 'offset'] as $f) {
                $v = $this->input($f);
                if ($v !== null && $v !== '') {
                    $filters[$f] = $v;
                }
            }

            $this->response->success($this->service->getLogs($filters), 'Audit logs retrieved');
        } catch (Throwable $e) {
            error_log('Audit log listing error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve audit logs', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
