<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\ServiceService;
use App\Validators\AppointmentValidator;

/**
 * Service Controller
 *
 * Handles HTTP requests for workshop services.
 */
class ServiceController extends Controller
{
    private ServiceService $service;
    private AppointmentValidator $validator;

public function __construct(
    \App\Core\Application $app,
    \App\Core\Request $request,
    \App\Core\Response $response,
    ?array $user = null
) {
    parent::__construct($app, $request, $response, $user);

    $this->service = new ServiceService();
    $this->validator = new AppointmentValidator();
}

    /**
     * GET /api/services - List services
     */
    public function index(): void
    {
        $activeOnly = $this->input('active_only', 'true') !== 'false';
        $services = $this->service->getAll($activeOnly);

        $this->response->success(
            array_map(fn($s) => $s->toArray(), $services),
            'Services retrieved successfully'
        );
    }

    /**
     * POST /api/services - Create service (Manager only)
     */
    public function store(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error('Only managers can manage services', Response::FORBIDDEN);
            return;
        }

        $errors = $this->validator->validateService($this->request);
        if ($this->validator->hasErrors()) {
            $this->response->error('Validation failed', Response::UNPROCESSABLE_ENTITY, $errors);
            return;
        }

        try {
            $service = $this->service->create([
                'service_name' => $this->input('service_name'),
                'duration_minutes' => (int) $this->input('duration_minutes', 60),
                'description' => $this->input('description'),
                'is_active' => $this->input('is_active', true),
            ]);

            $this->response->success($service->toArray(), 'Service created successfully', Response::CREATED);
        } catch (\Throwable $e) {
            $this->response->error('Failed to create service', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * GET /api/services/{id} - Get service details
     */
    public function show($id): void
    {
        $service = $this->service->getById((int) $id);

        if (!$service) {
            $this->response->error('Service not found', Response::NOT_FOUND);
            return;
        }

        $this->response->success($service->toArray(), 'Service retrieved successfully');
    }

    /**
     * PUT /api/services/{id} - Update service (Manager only)
     */
    public function update($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error('Only managers can manage services', Response::FORBIDDEN);
            return;
        }

        try {
            $service = $this->service->update((int) $id, [
                'service_name' => $this->input('service_name'),
                'description' => $this->input('description'),
                'duration_minutes' => $this->input('duration_minutes'),
                'is_active' => $this->input('is_active'),
            ]);

            if (!$service) {
                $this->response->error('Service not found', Response::NOT_FOUND);
                return;
            }

            $this->response->success($service->toArray(), 'Service updated successfully');
        } catch (\Throwable $e) {
            $this->response->error('Failed to update service', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * DELETE /api/services/{id} - Delete service (Manager only)
     */
    public function destroy($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error('Only managers can manage services', Response::FORBIDDEN);
            return;
        }

        try {
            $success = $this->service->delete((int) $id);
            if (!$success) {
                $this->response->error('Service not found', Response::NOT_FOUND);
                return;
            }

            $this->response->success(null, 'Service deleted successfully');
        } catch (\Throwable $e) {
            $this->response->error('Failed to delete service', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
