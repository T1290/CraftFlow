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
    $includeInactive = $this->input('include_inactive', 'false') === 'true';

    // Inactive services are visible only to managers and administrators.
    if ($includeInactive) {
        if (!$this->isAuthenticated()) {
            $this->response->error(
                'Authentication required',
                Response::UNAUTHORIZED
            );
            return;
        }

        if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error(
                'Only managers can view inactive services',
                Response::FORBIDDEN
            );
            return;
        }

        $services = $this->service->getAll(null);
    } else {
        // Public users receive active services only.
        $services = $this->service->getAll(true);
    }

    $this->response->success(
        array_map(fn($service) => $service->toArray(), $services),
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
        $this->response->error(
            'Service not found',
            Response::NOT_FOUND
        );
        return;
    }

    // Inactive services are visible only to managers and administrators.
    if (
        !$service->isActive &&
        (
            !$this->isAuthenticated() ||
            !$this->hasRole(['MANAGER', 'Administrator'])
        )
    ) {
        $this->response->error(
            'Service not found',
            Response::NOT_FOUND
        );
        return;
    }

    $this->response->success(
        $service->toArray(),
        'Service retrieved successfully'
    );
}

    /**
     * PUT /api/services/{id} - Update service (Manager only)
     */
    public function update($id): void
{
    if (!$this->isAuthenticated()) {
        $this->response->error(
            'Authentication required',
            Response::UNAUTHORIZED
        );
        return;
    }

    if (!$this->hasRole(['MANAGER', 'Administrator'])) {
        $this->response->error(
            'Only managers can manage services',
            Response::FORBIDDEN
        );
        return;
    }

    $errors = $this->validator->validateServiceUpdate($this->request);

    if ($this->validator->hasErrors()) {
        $this->response->error(
            'Validation failed',
            Response::UNPROCESSABLE_ENTITY,
            $errors
        );
        return;
    }

    try {
        $data = [];

        foreach (
            ['service_name', 'description', 'duration_minutes', 'is_active']
            as $field
        ) {
            if ($this->request->hasInput($field)) {
                $data[$field] = $this->request->getInput($field);
            }
        }

        $service = $this->service->update((int) $id, $data);

        if (!$service) {
            $this->response->error(
                'Service not found',
                Response::NOT_FOUND
            );
            return;
        }

        $this->response->success(
            $service->toArray(),
            'Service updated successfully'
        );
    } catch (\Throwable $e) {
        $this->response->error(
            'Failed to update service',
            Response::INTERNAL_SERVER_ERROR
        );
    }
}

    /**
     * DELETE /api/services/{id} - Delete service (Manager only)
     */
   
    /**
     * DELETE /api/services/{id} - Delete service (Manager only)
     */
/**
 * DELETE /api/services/{id} - Delete service (Manager only)
 */
public function destroy($id): void
{
    if (!$this->isAuthenticated()) {
        $this->response->error(
            'Authentication required',
            Response::UNAUTHORIZED
        );
        return;
    }

    if (!$this->hasRole(['MANAGER', 'Administrator'])) {
        $this->response->error(
            'Only managers can manage services',
            Response::FORBIDDEN
        );
        return;
    }

    try {
        $serviceId = (int) $id;

        $service = $this->service->getById($serviceId);

        if (!$service) {
            $this->response->error(
                'Service not found',
                Response::NOT_FOUND
            );
            return;
        }

        if ($this->service->hasAppointments($serviceId)) {
            $this->response->error(
                'This service has appointment history and cannot be deleted. Deactivate it instead.',
                Response::CONFLICT
            );
            return;
        }

        $success = $this->service->delete($serviceId);

        if (!$success) {
            $this->response->error(
                'Service could not be deleted',
                Response::CONFLICT
            );
            return;
        }

        $this->response->success(
            null,
            'Service deleted successfully'
        );
    } catch (\Throwable $e) {
        $this->response->error(
            'Failed to delete service',
            Response::INTERNAL_SERVER_ERROR
        );
    }
}
}
