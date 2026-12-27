<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\AppointmentService;
use App\Validators\AppointmentValidator;

/**
 * Appointment Controller
 *
 * Handles HTTP requests for appointment management.
 */
class AppointmentController extends Controller
{
    private AppointmentService $service;
    private AppointmentValidator $validator;

public function __construct(
    \App\Core\Application $app,
    \App\Core\Request $request,
    \App\Core\Response $response,
    ?array $user = null
) {
    parent::__construct($app, $request, $response, $user);

    $this->service = new AppointmentService();
    $this->validator = new AppointmentValidator();
}

    /**
     * GET /api/appointments - List appointments with optional filters
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $status = $this->request->getInput('status');
        $date = $this->request->getInput('date');
        $customerId = null;
        $workerId = null;

        $userRole = $this->getUserRole();
        $userId = $this->getUserId();

        // Role-based filtering
        if ($userRole === 'CUSTOMER') {
            $customerId = $userId;
        } elseif ($userRole === 'WORKER') {
            $workerId = $userId;
        } // MANAGER and ADMIN can see all (or filtered by query params)

        // Allow explicit filters for manager/admin
        if ($this->hasRole(['MANAGER', 'Administrator'])) {
            if ($this->request->hasInput('customer_id')) {
                $customerId = (int) $this->input('customer_id');
            }
            if ($this->request->hasInput('worker_id')) {
                $workerId = (int) $this->input('worker_id');
            }
        }

        $appointments = $this->service->getAll($status, $date, $customerId, $workerId);

        $this->response->success(
            array_map(fn($a) => $a->toArray(), $appointments),
            'Appointments retrieved successfully'
        );
    }

    /**
     * POST /api/appointments - Create appointment
     */
    public function store(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $errors = $this->validator->validateCreate($this->request);
        if ($this->validator->hasErrors()) {
            $this->response->error('Validation failed', Response::UNPROCESSABLE_ENTITY, $errors);
            return;
        }

        $userRole = $this->getUserRole();
        $userId = $this->getUserId();

        // Determine creation source and customer
        $creationSource = ($userRole === 'CUSTOMER') ? 'CUSTOMER' : 'MANAGER';
        $customerId = (int) $this->input('customer_id');

        // Customers can only create for themselves
        if ($userRole === 'CUSTOMER') {
            $creationSource = 'CUSTOMER';
            $customerId = $userId;
        }

        // Managers can create for any customer
        if (!in_array($userRole, ['CUSTOMER', 'MANAGER', 'Administrator'], true)) {
            $this->response->error('Insufficient permissions', Response::FORBIDDEN);
            return;
        }

        try {
            $appointment = $this->service->create([
                'customer_id' => $customerId,
                'service_id' => (int) $this->input('service_id'),
                'created_by' => $userId,
                'creation_source' => $creationSource,
                'appointment_date' => $this->input('appointment_date'),
                'start_time' => $this->input('start_time'),
                'end_time' => $this->input('end_time'),
                'purpose' => $this->input('purpose'),
                'description' => $this->input('description'),
                'assigned_user_id' => $this->input('assigned_user_id') ?: null,
                'manager_notes' => $this->input('manager_notes'),
            ]);

            $this->response->success(
                $appointment->toArray(),
                'Appointment created successfully',
                Response::CREATED
            );
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
} catch (\Throwable $e) {
    error_log(
        'Appointment creation failed: ' .
        $e->getMessage() .
        PHP_EOL .
        $e->getTraceAsString()
    );

    $this->response->error('Failed to create appointment', Response::INTERNAL_SERVER_ERROR);
}
    }

    /**
     * GET /api/appointments/{id} - Get appointment details
     */
    public function show($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $appointmentId = (int) $id;
        $userRole = $this->getUserRole();
        $userId = $this->getUserId();

        $customerId = null;
        if ($userRole === 'CUSTOMER') {
            $customerId = $userId;
        }

        $appointment = $this->service->getById($appointmentId, $customerId);

        if (!$appointment) {
            $this->response->error('Appointment not found or access denied', Response::NOT_FOUND);
            return;
        }

        $this->response->success($appointment->toArray(), 'Appointment retrieved successfully');
    }

    /**
     * PUT /api/appointments/{id} - Update appointment
     */
    public function update($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $appointmentId = (int) $id;
        $appointment = $this->service->getById($appointmentId);

        if (!$appointment) {
            $this->response->error('Appointment not found', Response::NOT_FOUND);
            return;
        }

        $userRole = $this->getUserRole();
        $userId = $this->getUserId();

        // Only manager can update non-status fields
        if (!in_array($userRole, ['MANAGER', 'Administrator'], true)) {
            $this->response->error('Insufficient permissions', Response::FORBIDDEN);
            return;
        }

        try {
            // Update allowed fields
            if ($this->request->hasInput('purpose')) {
                $appointment->purpose = $this->input('purpose');
            }
            if ($this->request->hasInput('description')) {
                $appointment->description = $this->input('description');
            }
            if ($this->request->hasInput('manager_notes')) {
                $appointment->managerNotes = $this->input('manager_notes');
            }

            $this->service->getAppointmentRepo()->update($appointment);

            $this->response->success($appointment->toArray(), 'Appointment updated successfully');
        } catch (\Throwable $e) {
            $this->response->error('Failed to update appointment', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * DELETE /api/appointments/{id} - Cancel appointment
     */
    public function destroy($id): void
    {
        $this->cancel($id);
    }

    /**
     * PUT /api/appointments/{id}/approve - Approve appointment (Manager)
     */
    public function approve($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error('Only managers can approve appointments', Response::FORBIDDEN);
            return;
        }

        $reason = $this->input('reason', '');

        try {
            $appointment = $this->service->approve((int) $id, $this->getUserId(), $reason);
            $this->response->success($appointment->toArray(), 'Appointment approved successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            $this->response->error('Failed to approve appointment', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/appointments/{id}/reject - Reject appointment (Manager)
     */
    public function reject($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

       if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error('Only managers can reject appointments', Response::FORBIDDEN);
            return;
        }

        $reason = $this->input('reason', '');
        if (trim($reason) === '') {
            $this->response->error('Rejection reason is required', Response::UNPROCESSABLE_ENTITY);
            return;
        }

        try {
           $appointment = $this->service->reject(
    (int) $id,
    $this->getUserId(),
    $reason,
    $this->getUserRole()
);
            $this->response->success($appointment->toArray(), 'Appointment rejected successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            $this->response->error('Failed to reject appointment', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/appointments/{id}/reschedule - Reschedule appointment
     */
    public function reschedule($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $errors = $this->validator->validateReschedule($this->request);
        if ($this->validator->hasErrors()) {
            $this->response->error('Validation failed', Response::UNPROCESSABLE_ENTITY, $errors);
            return;
        }

        $userRole = $this->getUserRole();
        $userId = $this->getUserId();

        try {
            if ($userRole === 'CUSTOMER') {
                $appointment = $this->service->reschedule(
                    (int) $id,
                    [
                        'appointment_date' => $this->input('appointment_date'),
                        'start_time' => $this->input('start_time'),
                        'end_time' => $this->input('end_time'),
                        'assigned_user_id' => $this->input('assigned_user_id') ?: null,
                    ],
                    customerId: $userId
                );
            } elseif (in_array($userRole, ['MANAGER', 'Administrator'], true)) {
                $appointment = $this->service->reschedule(
                    (int) $id,
                    [
                        'appointment_date' => $this->input('appointment_date'),
                        'start_time' => $this->input('start_time'),
                        'end_time' => $this->input('end_time'),
                        'assigned_user_id' => $this->input('assigned_user_id') ?: null,
                    ],
                    managerId: $userId
                );
            } else {
                $this->response->error('Insufficient permissions', Response::FORBIDDEN);
                return;
            }

            $this->response->success($appointment->toArray(), 'Appointment rescheduled successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            $this->response->error('Failed to reschedule appointment', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/appointments/{id}/cancel - Cancel appointment
     */
    public function cancel($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }
                if (!$this->hasRole(['CUSTOMER', 'MANAGER', 'Administrator'])) {
            $this->response->error(
                'Only customers and managers can cancel appointments',
                Response::FORBIDDEN
            );
            return;
        }
        $userRole = $this->getUserRole();
        $userId = $this->getUserId();
        $reason = $this->input('reason');

        try {
            $appointment = $this->service->cancel((int) $id, $userId, $userRole, $reason);
            $this->response->success($appointment->toArray(), 'Appointment cancelled successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            $this->response->error('Failed to cancel appointment', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/appointments/{id}/complete - Complete appointment (Manager/Worker)
     */
    public function complete($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $userRole = $this->getUserRole();
        $userId = $this->getUserId();

        if (!in_array($userRole, ['MANAGER', 'WORKER', 'Administrator'], true)) {
            $this->response->error('Insufficient permissions', Response::FORBIDDEN);
            return;
        }

        try {
            $appointment = $this->service->complete((int) $id, $userId, $userRole);
            $this->response->success($appointment->toArray(), 'Appointment completed successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            $this->response->error('Failed to complete appointment', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/appointments/{id}/no-show - Record no-show (Manager)
     */
    public function noShow($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error('Only managers can record no-shows', Response::FORBIDDEN);
            return;
        }

        try {
            $appointment = $this->service->recordNoShow((int) $id, $this->getUserId());
            $this->response->success($appointment->toArray(), 'No-show recorded successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            $this->response->error('Failed to record no-show', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * PUT /api/appointments/{id}/assign-worker - Assign worker (Manager)
     */
    public function assignWorker($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        if (!$this->hasRole(['MANAGER', 'Administrator'])) {
            $this->response->error('Only managers can assign workers', Response::FORBIDDEN);
            return;
        }

        $workerId = $this->input('assigned_user_id');
        if (!$workerId || !is_numeric($workerId)) {
            $this->response->error('Worker ID is required', Response::UNPROCESSABLE_ENTITY);
            return;
        }

        try {
            $appointment = $this->service->assignWorker((int) $id, (int) $workerId, $this->getUserId());
            $this->response->success($appointment->toArray(), 'Worker assigned successfully');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            $this->response->error('Failed to assign worker', Response::INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * GET /api/appointments/availability - Check availability
     */
    public function checkAvailability(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $date = $this->input('appointment_date');
        $startTime = $this->input('start_time');
        $endTime = $this->input('end_time');
        $workerId = $this->input('worker_id') ?: null;
        $excludeId = $this->input('exclude_id') ?: null;

        if (!$date || !$startTime || !$endTime) {
            $this->response->error('Date, start time, and end time are required', Response::BAD_REQUEST);
            return;
        }

        $result = $this->service->checkAvailability($date, $startTime, $endTime, $workerId, $excludeId);
        $this->response->success($result, 'Availability checked');
    }

    /**
     * GET /api/appointments/history/{id} - Get appointment status history
     */
    public function history($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $appointmentId = (int) $id;
        $appointment = $this->service->getById($appointmentId);

        if (!$appointment) {
            $this->response->error('Appointment not found', Response::NOT_FOUND);
            return;
        }

        // Customer ownership check
        if ($this->getUserRole() === 'CUSTOMER' && $appointment->customerId !== $this->getUserId()) {
            $this->response->error('Access denied', Response::FORBIDDEN);
            return;
        }

        $history = $this->service->getHistory($appointmentId);
        $this->response->success(
            array_map(fn($h) => $h->toArray(), $history),
            'Appointment history retrieved'
        );
    }

    /**
     * Get the appointment repository (for internal use).
     */
    public function getAppointmentRepo(): \App\Repositories\AppointmentRepository
    {
        return new \App\Repositories\AppointmentRepository();
    }
}
