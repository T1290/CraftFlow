<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\TaskService;
use InvalidArgumentException;
use Throwable;

class TaskController extends Controller
{
    private TaskService $service;

    public function __construct($app, $request, $response, ?array $user = null)
    {
        parent::__construct($app, $request, $response, $user);
        $this->service = new TaskService();
    }

    /**
     * GET /api/tasks — manager: all tasks (filterable); worker: own tasks only.
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $role = $this->getUserRole();
        if (!in_array($role, ['MANAGER', 'WORKER'], true)) {
            $this->response->error('Access denied', Response::FORBIDDEN);
            return;
        }

        try {
            $filters = [];

            if ($role === 'MANAGER') {
                foreach (['worker_id', 'order_id', 'status', 'priority'] as $f) {
                    $v = $this->input($f);
                    if ($v !== null && $v !== '') {
                        $filters[$f] = $v;
                    }
                }
            }

            $search = $this->input('search');
            if (is_string($search) && trim($search) !== '') {
                $filters['search'] = trim($search);
            }

            $tasks = $this->service->getAll($filters, $role, $this->getUserId());
            $this->response->success($tasks, 'Tasks retrieved');
        } catch (Throwable $e) {
            error_log('Task listing error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve tasks', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * POST /api/tasks — manager only.
     */
    public function store(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }
        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error('Only managers can create tasks', Response::FORBIDDEN);
            return;
        }

        try {
            $taskId = $this->service->create($this->request->body, $this->getUserId());
            $this->response->success(['task_id' => $taskId], 'Task created', Response::CREATED);
        } catch (InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (Throwable $e) {
            error_log('Task creation error: ' . $e->getMessage());
            $this->response->error('Unable to create task', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * GET /api/tasks/{id} — manager: any; worker: own only (404 otherwise).
     */
    public function show(string $id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }
        $role = $this->getUserRole();
        if (!in_array($role, ['MANAGER', 'WORKER'], true)) {
            $this->response->error('Access denied', Response::FORBIDDEN);
            return;
        }

        $taskId = filter_var($id, FILTER_VALIDATE_INT);
        if ($taskId === false || $taskId <= 0) {
            $this->response->error('Invalid task ID', Response::BAD_REQUEST);
            return;
        }

        try {
            $task = $this->service->getById($taskId, $role, $this->getUserId());
            if (!$task) {
                $this->response->error('Task not found', Response::NOT_FOUND);
                return;
            }
            $this->response->success($task, 'Task retrieved');
        } catch (Throwable $e) {
            error_log('Task fetch error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve task', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/tasks/{id} — manager: full update; worker: restricted fields on own task.
     */
    public function update(string $id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }
        $role = $this->getUserRole();
        if (!in_array($role, ['MANAGER', 'WORKER'], true)) {
            $this->response->error('Access denied', Response::FORBIDDEN);
            return;
        }

        $taskId = filter_var($id, FILTER_VALIDATE_INT);
        if ($taskId === false || $taskId <= 0) {
            $this->response->error('Invalid task ID', Response::BAD_REQUEST);
            return;
        }

        try {
            $task = $role === 'MANAGER'
                ? $this->service->updateByManager($taskId, $this->request->body, $this->getUserId())
                : $this->service->updateByWorker($taskId, $this->request->body, $this->getUserId());

            $this->response->success($task, 'Task updated');
        } catch (InvalidArgumentException $e) {
            $status = $e->getMessage() === 'Task not found' ? Response::NOT_FOUND : Response::UNPROCESSABLE_ENTITY;
            $this->response->error($e->getMessage(), $status);
        } catch (Throwable $e) {
            error_log('Task update error: ' . $e->getMessage());
            $this->response->error('Unable to update task', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
