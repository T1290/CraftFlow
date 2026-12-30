<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\OrderService;
use Throwable;

class OrderController extends Controller
{
    private OrderService $orderService;

    public function __construct(
        $app,
        $request,
        $response,
        ?array $user = null
    ) {
        parent::__construct($app, $request, $response, $user);

        $this->orderService = new OrderService();
    }
        public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error(
                'Authentication required',
                \App\Core\Response::UNAUTHORIZED
            );
            return;
        }

        $role = $this->getUserRole();

        if (!in_array($role, ['MANAGER', 'CUSTOMER'], true)) {
            $this->response->error(
                'Access denied',
                \App\Core\Response::FORBIDDEN
            );
            return;
        }

        try {
            $customerId = $role === 'CUSTOMER'
                ? $this->getUserId()
                : null;

            $status = $this->input('status');

            if ($status !== null && !is_string($status)) {
                $this->response->error(
                    'Invalid order status filter',
                    \App\Core\Response::UNPROCESSABLE_ENTITY
                );
                return;
            }

            $orders = $this->orderService->getAll(
                $customerId,
                $status
            );

            $this->response->success($orders, 'Orders retrieved successfully');

        } catch (Throwable $e) {
            error_log('Order listing error: ' . $e->getMessage());

            $this->response->error(
                'Unable to retrieve orders',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }
        public function store(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error(
                'Authentication required',
                \App\Core\Response::UNAUTHORIZED
            );
            return;
        }

        if ($this->getUserRole() !== 'CUSTOMER') {
            $this->response->error(
                'Only customers can create orders',
                \App\Core\Response::FORBIDDEN
            );
            return;
        }

        try {
            $data = [
                'customer_id' => $this->getUserId(),
                'created_by' => $this->getUserId(),
                'product_name' => $this->input('product_name'),
                'quantity' => $this->input('quantity'),
                'order_description' => $this->input('order_description'),
                'design_details' => $this->input('design_details'),
                'dimensions' => $this->input('dimensions'),
                'material_requirements' => $this->input('material_requirements'),
                'color' => $this->input('color'),
                'special_requests' => $this->input('special_requests'),
            ];

            $orderId = $this->orderService->create($data);

            $this->response->success(
                ['order_id' => $orderId],
                'Order submitted successfully',
                \App\Core\Response::CREATED
            );

        } catch (\InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                \App\Core\Response::UNPROCESSABLE_ENTITY
            );

        } catch (Throwable $e) {
            error_log('Order creation error: ' . $e->getMessage());

            $this->response->error(
                'Unable to submit order',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }
public function updatePricing(string $id): void
{
        if (!$this->isAuthenticated()) {
        $this->response->error(
            'Authentication required',
            \App\Core\Response::UNAUTHORIZED
        );
        return;
    }
    $id = filter_var($id, FILTER_VALIDATE_INT);

    if ($id === false || $id <= 0) {
        $this->response->error(
            'Invalid order ID',
            \App\Core\Response::BAD_REQUEST
        );
        return;
    }

        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error(
                'Only managers can update order pricing',
                \App\Core\Response::FORBIDDEN
            );
            return;
        }

        try {
            $agreedPrice = $this->input('agreed_price');
            $status = $this->input('order_status');

            if (
                !is_string($agreedPrice) ||
                !is_string($status)
            ) {
                $this->response->error(
                    'Agreed price and order status are required',
                    \App\Core\Response::UNPROCESSABLE_ENTITY
                );
                return;
            }

            $order = $this->orderService->updatePricingAndStatus(
                $id,
                $agreedPrice,
                $status
            );

            $this->response->success(
                $order,
                'Order pricing and status updated successfully'
            );

        } catch (\InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                \App\Core\Response::UNPROCESSABLE_ENTITY
            );

        } catch (Throwable $e) {
            error_log('Order pricing update error: ' . $e->getMessage());

            $this->response->error(
                'Unable to update order',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }
public function show(string $id): void
{
        if (!$this->isAuthenticated()) {
        $this->response->error(
            'Authentication required',
            \App\Core\Response::UNAUTHORIZED
        );
        return;
    }
    $id = filter_var($id, FILTER_VALIDATE_INT);

    if ($id === false || $id <= 0) {
        $this->response->error(
            'Invalid order ID',
            \App\Core\Response::BAD_REQUEST
        );
        return;
    }

        $role = $this->getUserRole();

        if (!in_array($role, ['MANAGER', 'CUSTOMER'], true)) {
            $this->response->error(
                'Access denied',
                \App\Core\Response::FORBIDDEN
            );
            return;
        }

        try {
            $order = $this->orderService->getById($id);

            if (!$order) {
                $this->response->error(
                    'Order not found',
                    \App\Core\Response::NOT_FOUND
                );
                return;
            }

            if (
                $role === 'CUSTOMER' &&
                (int) $order['customer_id'] !== $this->getUserId()
            ) {
                $this->response->error(
                    'Access denied',
                    \App\Core\Response::FORBIDDEN
                );
                return;
            }

            $this->response->success(
                $order,
                'Order retrieved successfully'
            );

        } catch (Throwable $e) {
            error_log('Order retrieval error: ' . $e->getMessage());

            $this->response->error(
                'Unable to retrieve order',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * GET /api/deliveries — manager: orders with delivery information.
     */
    public function deliveries(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', \App\Core\Response::UNAUTHORIZED);
            return;
        }

        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error('Only managers can view deliveries', \App\Core\Response::FORBIDDEN);
            return;
        }

        try {
            $deliveryStatus = $this->input('delivery_status');
            if ($deliveryStatus !== null && !is_string($deliveryStatus)) {
                $this->response->error('Invalid delivery status filter', \App\Core\Response::UNPROCESSABLE_ENTITY);
                return;
            }

            $orders = $this->orderService->getAll(null, null, $deliveryStatus);
            $this->response->success($orders, 'Deliveries retrieved');
        } catch (Throwable $e) {
            error_log('Delivery listing error: ' . $e->getMessage());
            $this->response->error('Unable to retrieve deliveries', \App\Core\Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/orders/{id}/delivery — manager: update delivery status/dates.
     */
    public function updateDelivery(string $id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', \App\Core\Response::UNAUTHORIZED);
            return;
        }

        $orderId = filter_var($id, FILTER_VALIDATE_INT);
        if ($orderId === false || $orderId <= 0) {
            $this->response->error('Invalid order ID', \App\Core\Response::BAD_REQUEST);
            return;
        }

        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error('Only managers can update deliveries', \App\Core\Response::FORBIDDEN);
            return;
        }

        try {
            $order = $this->orderService->updateDelivery($orderId, $this->request->body, $this->getUserId());
            $this->response->success($order, 'Delivery updated');
        } catch (\InvalidArgumentException $e) {
            $status = $e->getMessage() === 'Order not found'
                ? \App\Core\Response::NOT_FOUND
                : \App\Core\Response::UNPROCESSABLE_ENTITY;
            $this->response->error($e->getMessage(), $status);
        } catch (Throwable $e) {
            error_log('Delivery update error: ' . $e->getMessage());
            $this->response->error('Unable to update delivery', \App\Core\Response::INTERNAL_SERVER_ERROR);
        }
    }
}