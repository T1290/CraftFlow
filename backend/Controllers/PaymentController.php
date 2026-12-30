<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\PaymentService;
use Throwable;
use InvalidArgumentException;

class PaymentController extends Controller
{
    private PaymentService $paymentService;

    public function __construct(
        $app,
        $request,
        $response,
        ?array $user = null
    ) {
        parent::__construct($app, $request, $response, $user);

        $this->paymentService = new PaymentService();
    }

    /**
     * Submit a customer payment.
     */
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
                'Only customers can submit payments',
                \App\Core\Response::FORBIDDEN
            );
            return;
        }

        try {
            $data = [
                'order_id' => $this->input('order_id'),
                'amount' => $this->input('amount'),
                'payment_method' => $this->input('payment_method'),
                'transaction_reference' => $this->input('transaction_reference'),
                'payment_type' => $this->input('payment_type'),
            ];

            $submissionId = $this->paymentService->submit(
                $data,
                $this->getUserId()
            );

            $this->response->success(
                ['submission_id' => $submissionId],
                'Payment submitted for verification',
                \App\Core\Response::CREATED
            );

        } catch (InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                \App\Core\Response::UNPROCESSABLE_ENTITY
            );

        } catch (Throwable $e) {
            error_log('Payment submission error: ' . $e->getMessage());

            $this->response->error(
                'Unable to submit payment',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Retrieve payment submissions.
     */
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
                    'Invalid payment status filter',
                    \App\Core\Response::UNPROCESSABLE_ENTITY
                );
                return;
            }

            $submissions = $this->paymentService->getSubmissions(
                $customerId,
                $status
            );

            $this->response->success(
                $submissions,
                'Payment submissions retrieved successfully'
            );

        } catch (InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                \App\Core\Response::UNPROCESSABLE_ENTITY
            );

        } catch (Throwable $e) {
            error_log('Payment listing error: ' . $e->getMessage());

            $this->response->error(
                'Unable to retrieve payment submissions',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }
        /**
     * Approve a customer payment submission.
     */
    public function approve(string $id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error(
                'Authentication required',
                \App\Core\Response::UNAUTHORIZED
            );
            return;
        }

        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error(
                'Only managers can approve payments',
                \App\Core\Response::FORBIDDEN
            );
            return;
        }

        $submissionId = filter_var($id, FILTER_VALIDATE_INT);

        if ($submissionId === false || $submissionId <= 0) {
            $this->response->error(
                'Invalid payment submission ID',
                \App\Core\Response::BAD_REQUEST
            );
            return;
        }

        try {
            $reviewNotes = $this->input('review_notes');

            if ($reviewNotes !== null && !is_string($reviewNotes)) {
                $this->response->error(
                    'Invalid review notes',
                    \App\Core\Response::UNPROCESSABLE_ENTITY
                );
                return;
            }

            $paymentId = $this->paymentService->approve(
                $submissionId,
                $this->getUserId(),
                $reviewNotes
            );

            $this->response->success(
                ['payment_id' => $paymentId],
                'Payment approved successfully'
            );

        } catch (InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                \App\Core\Response::UNPROCESSABLE_ENTITY
            );

        } catch (Throwable $e) {
            error_log('Payment approval error: ' . $e->getMessage());

            $this->response->error(
                'Unable to approve payment',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }
        /**
     * Reject a customer payment submission.
     */
    public function reject(string $id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error(
                'Authentication required',
                \App\Core\Response::UNAUTHORIZED
            );
            return;
        }

        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error(
                'Only managers can reject payments',
                \App\Core\Response::FORBIDDEN
            );
            return;
        }

        $submissionId = filter_var($id, FILTER_VALIDATE_INT);

        if ($submissionId === false || $submissionId <= 0) {
            $this->response->error(
                'Invalid payment submission ID',
                \App\Core\Response::BAD_REQUEST
            );
            return;
        }

        try {
            $reviewNotes = $this->input('review_notes');

            if (!is_string($reviewNotes)) {
                $this->response->error(
                    'A rejection reason is required',
                    \App\Core\Response::UNPROCESSABLE_ENTITY
                );
                return;
            }

            $this->paymentService->reject(
                $submissionId,
                $this->getUserId(),
                $reviewNotes
            );

            $this->response->success(
                null,
                'Payment rejected successfully'
            );

        } catch (InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                \App\Core\Response::UNPROCESSABLE_ENTITY
            );

        } catch (Throwable $e) {
            error_log('Payment rejection error: ' . $e->getMessage());

            $this->response->error(
                'Unable to reject payment',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }
        /**
     * Record a payment received directly by the workshop.
     */
    public function record(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error(
                'Authentication required',
                \App\Core\Response::UNAUTHORIZED
            );
            return;
        }

        if ($this->getUserRole() !== 'MANAGER') {
            $this->response->error(
                'Only managers can record payments',
                \App\Core\Response::FORBIDDEN
            );
            return;
        }

        try {
            $orderId = filter_var(
                $this->input('order_id'),
                FILTER_VALIDATE_INT
            );

            if ($orderId === false || $orderId <= 0) {
                $this->response->error(
                    'Invalid order ID',
                    \App\Core\Response::UNPROCESSABLE_ENTITY
                );
                return;
            }

            $amount = $this->input('amount');
            $method = $this->input('payment_method');
            $type = $this->input('payment_type');
            $notes = $this->input('notes');

            if (
                !is_string($amount) ||
                !is_string($method) ||
                !is_string($type) ||
                ($notes !== null && !is_string($notes))
            ) {
                $this->response->error(
                    'Invalid payment details',
                    \App\Core\Response::UNPROCESSABLE_ENTITY
                );
                return;
            }

            $paymentId = $this->paymentService->recordDirect(
                $orderId,
                $this->getUserId(),
                $amount,
                $method,
                $type,
                $notes
            );

            $this->response->success(
                ['payment_id' => $paymentId],
                'Payment recorded successfully',
                \App\Core\Response::CREATED
            );

        } catch (InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                \App\Core\Response::UNPROCESSABLE_ENTITY
            );

        } catch (Throwable $e) {
            error_log('Direct payment recording error: ' . $e->getMessage());

            $this->response->error(
                'Unable to record payment',
                \App\Core\Response::INTERNAL_SERVER_ERROR
            );
        }
    }
}