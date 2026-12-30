<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\InventoryService;
use InvalidArgumentException;
use Throwable;

class InventoryController extends Controller
{
    private InventoryService $service;

    public function __construct($app, $request, $response, ?array $user = null)
    {
        parent::__construct($app, $request, $response, $user);
        $this->service = new InventoryService();
    }

    private function requireManager(): bool
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return false;
        }
        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error('Inventory management is restricted to managers', Response::FORBIDDEN);
            return false;
        }
        return true;
    }

    /**
     * GET /api/inventory/materials
     */
    public function materials(): void
    {
        if (!$this->requireManager()) {
            return;
        }

        try {
            $filters = [];
            foreach (['is_active', 'low_stock', 'search'] as $f) {
                $v = $this->input($f);
                if ($v !== null && $v !== '') {
                    $filters[$f] = $v;
                }
            }
            $this->response->success($this->service->getMaterials($filters), 'Materials retrieved');
        } catch (Throwable $e) {
            error_log('Material listing error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve materials', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * POST /api/inventory/materials
     */
    public function storeMaterial(): void
    {
        if (!$this->requireManager()) {
            return;
        }

        try {
            $id = $this->service->createMaterial($this->request->body, $this->getUserId());
            $this->response->success(['material_id' => $id], 'Material created', Response::CREATED);
        } catch (InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (Throwable $e) {
            error_log('Material creation error: ' . $e->getMessage());
            $this->response->error('Unable to create material', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * GET /api/inventory/materials/{id}
     */
    public function showMaterial(string $id): void
    {
        if (!$this->requireManager()) {
            return;
        }

        $materialId = filter_var($id, FILTER_VALIDATE_INT);
        if ($materialId === false || $materialId <= 0) {
            $this->response->error('Invalid material ID', Response::BAD_REQUEST);
            return;
        }

        try {
            $material = $this->service->getMaterial($materialId);
            if (!$material) {
                $this->response->error('Material not found', Response::NOT_FOUND);
                return;
            }
            $this->response->success($material, 'Material retrieved');
        } catch (Throwable $e) {
            error_log('Material fetch error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve material', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/inventory/materials/{id}
     */
    public function updateMaterial(string $id): void
    {
        if (!$this->requireManager()) {
            return;
        }

        $materialId = filter_var($id, FILTER_VALIDATE_INT);
        if ($materialId === false || $materialId <= 0) {
            $this->response->error('Invalid material ID', Response::BAD_REQUEST);
            return;
        }

        try {
            $material = $this->service->updateMaterial($materialId, $this->request->body, $this->getUserId());
            $this->response->success($material, 'Material updated');
        } catch (InvalidArgumentException $e) {
            $status = $e->getMessage() === 'Material not found' ? Response::NOT_FOUND : Response::UNPROCESSABLE_ENTITY;
            $this->response->error($e->getMessage(), $status);
        } catch (Throwable $e) {
            error_log('Material update error: ' . $e->getMessage());
            $this->response->error('Unable to update material', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * DELETE /api/inventory/materials/{id} — deletes when no stock history,
     * otherwise deactivates to preserve the transaction trail.
     */
    public function destroyMaterial(string $id): void
    {
        if (!$this->requireManager()) {
            return;
        }

        $materialId = filter_var($id, FILTER_VALIDATE_INT);
        if ($materialId === false || $materialId <= 0) {
            $this->response->error('Invalid material ID', Response::BAD_REQUEST);
            return;
        }

        try {
            $this->service->deleteMaterial($materialId, $this->getUserId());
            $this->response->success(null, 'Material removed');
        } catch (InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::NOT_FOUND);
        } catch (Throwable $e) {
            error_log('Material delete error: ' . $e->getMessage());
            $this->response->error('Unable to remove material', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * GET /api/inventory/transactions
     */
    public function transactions(): void
    {
        if (!$this->requireManager()) {
            return;
        }

        try {
            $filters = [];
            foreach (['material_id', 'type', 'from', 'to'] as $f) {
                $v = $this->input($f);
                if ($v !== null && $v !== '') {
                    $filters[$f] = $v;
                }
            }
            $this->response->success($this->service->getTransactions($filters), 'Stock transactions retrieved');
        } catch (Throwable $e) {
            error_log('Stock transaction listing error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve stock transactions', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * POST /api/inventory/transactions — record STOCK_IN or STOCK_OUT.
     */
    public function storeTransaction(): void
    {
        if (!$this->requireManager()) {
            return;
        }

        try {
            $id = $this->service->recordTransaction($this->request->body, $this->getUserId());
            $this->response->success(['transaction_id' => $id], 'Stock transaction recorded', Response::CREATED);
        } catch (InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (Throwable $e) {
            error_log('Stock transaction error: ' . $e->getMessage());
            $this->response->error('Unable to record stock transaction', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
