<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\UserService;
use App\Validators\UserValidator;

/**
 * Worker Controller
 *
 * Handles worker account management (Manager only).
 * The backend always assigns WORKER role; frontend-supplied roles are ignored.
 */
class WorkerController extends Controller
{
    private UserService $service;
    private UserValidator $validator;

    public function __construct(
        \App\Core\Application $app,
        \App\Core\Request $request,
        \App\Core\Response $response,
        ?array $user = null
    ) {
        parent::__construct($app, $request, $response, $user);

        $this->service = new UserService();
        $this->validator = new UserValidator();
    }

    /**
     * GET /api/workers - List all workers
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER'])) {
            $this->response->error('Only managers can view workers', Response::FORBIDDEN);
            return;
        }

        $status = $this->input('status');
        $workers = $this->service->getAll('WORKER', $status);

        $this->response->success(
            array_map(fn($w) => $w->toArray(), $workers),
            'Workers retrieved successfully'
        );
    }

    /**
     * POST /api/workers - Create a worker account (Manager only)
     */
    public function store(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER'])) {
            $this->response->error('Only managers can create workers', Response::FORBIDDEN);
            return;
        }

        $errors = $this->validator->validateCreate($this->request);
        if ($this->validator->hasErrors()) {
            $this->response->error('Validation failed', Response::UNPROCESSABLE_ENTITY, $errors);
            return;
        }

        try {
            // Backend always assigns WORKER role - ignore frontend-supplied role
            $data = [
                'full_name' => $this->input('full_name'),
                'username' => $this->input('username'),
                'email' => $this->input('email'),
                'phone_number' => $this->input('phone_number'),
                'password' => $this->input('password'),
                'role' => 'WORKER',
                'account_status' => $this->input('account_status', 'ACTIVE'),
            ];

            $worker = $this->service->create($data);

            $this->response->success(
                $worker->toArray(),
                'Worker created successfully',
                Response::CREATED
            );
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            error_log('Worker creation failed: ' . $e->getMessage());
            $this->response->error('Failed to create worker', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * GET /api/workers/{id} - Get worker details
     */
    public function show($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER'])) {
            $this->response->error('Only managers can view worker details', Response::FORBIDDEN);
            return;
        }

        $worker = $this->service->getById((int) $id);

        if (!$worker || $worker->role !== 'WORKER') {
            $this->response->error('Worker not found', Response::NOT_FOUND);
            return;
        }

        $this->response->success($worker->toArray(), 'Worker retrieved successfully');
    }

    /**
     * PUT /api/workers/{id} - Update worker (Manager only)
     */
    public function update($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER'])) {
            $this->response->error('Only managers can update workers', Response::FORBIDDEN);
            return;
        }

        if (!$this->findWorkerOrNull((int) $id)) {
            $this->response->error('Worker not found', Response::NOT_FOUND);
            return;
        }

        $errors = $this->validator->validateUpdate($this->request);
        if ($this->validator->hasErrors()) {
            $this->response->error('Validation failed', Response::UNPROCESSABLE_ENTITY, $errors);
            return;
        }

        try {
            // Backend controls role assignment - ignore frontend role changes
            $data = [
                'full_name' => $this->input('full_name'),
                'username' => $this->input('username'),
                'email' => $this->input('email'),
                'phone_number' => $this->input('phone_number'),
                'account_status' => $this->input('account_status'),
            ];

            // Remove null values
            $data = array_filter($data, fn($v) => $v !== null);

            $worker = $this->service->update((int) $id, $data);

            if (!$worker) {
                $this->response->error('Worker not found', Response::NOT_FOUND);
                return;
            }

            $this->response->success($worker->toArray(), 'Worker updated successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            error_log('Worker update failed: ' . $e->getMessage());
            $this->response->error('Failed to update worker', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/workers/{id}/status - Activate/deactivate worker (Manager only)
     */
    public function updateStatus($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER'])) {
            $this->response->error('Only managers can change worker status', Response::FORBIDDEN);
            return;
        }

        if (!$this->findWorkerOrNull((int) $id)) {
            $this->response->error('Worker not found', Response::NOT_FOUND);
            return;
        }

        $status = $this->input('account_status');

        if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
            $this->response->error('Invalid account status', Response::UNPROCESSABLE_ENTITY);
            return;
        }

        try {
            $success = $this->service->updateStatus((int) $id, $status);

            if (!$success) {
                $this->response->error('Worker not found', Response::NOT_FOUND);
                return;
            }

            $this->response->success(null, 'Worker status updated successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            error_log('Worker status update failed: ' . $e->getMessage());
            $this->response->error('Failed to update worker status', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Fetch a user only if they exist and have the WORKER role.
     * Prevents worker endpoints from modifying CUSTOMER or MANAGER accounts.
     */
    private function findWorkerOrNull(int $id): ?\App\Entities\User
    {
        $user = $this->service->getById($id);

        return ($user !== null && $user->role === 'WORKER') ? $user : null;
    }

    /**
     * DELETE /api/workers/{id} - Delete worker (Manager only)
     */
    public function destroy($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER'])) {
            $this->response->error('Only managers can delete workers', Response::FORBIDDEN);
            return;
        }

        if (!$this->findWorkerOrNull((int) $id)) {
            $this->response->error('Worker not found', Response::NOT_FOUND);
            return;
        }

        try {
            $success = $this->service->delete((int) $id);

            if (!$success) {
                $this->response->error('Worker not found', Response::NOT_FOUND);
                return;
            }

            $this->response->success(null, 'Worker deleted successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::CONFLICT);
        } catch (\Throwable $e) {
            error_log('Worker deletion failed: ' . $e->getMessage());
            $this->response->error('Failed to delete worker', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
