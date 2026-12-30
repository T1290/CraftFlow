<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\ReportService;
use Throwable;

class ReportController extends Controller
{
    private ReportService $service;

    public function __construct($app, $request, $response, ?array $user = null)
    {
        parent::__construct($app, $request, $response, $user);
        $this->service = new ReportService();
    }

    /**
     * GET /api/reports/summary?from=YYYY-MM-DD&to=YYYY-MM-DD — manager only.
     */
    public function summary(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }
        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error('Only managers can view reports', Response::FORBIDDEN);
            return;
        }

        try {
            $data = $this->service->summary(
                $this->input('from'),
                $this->input('to')
            );
            $this->response->success($data, 'Report summary retrieved');
        } catch (Throwable $e) {
            error_log('Report error: ' . $e->getMessage());
            $this->response->error('Unable to generate report', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
