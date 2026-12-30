<?php

declare(strict_types=1);

namespace App\Validators;

use App\Core\Request;

/**
 * Appointment Validator
 *
 * Validates appointment input data for creation, update, rescheduling, etc.
 */
class AppointmentValidator
{
    /** @var array<string, string[]> Validation errors keyed by field */
    private array $errors = [];

    /**
     * Validate appointment creation data.
     */
    public function validateCreate(Request $request): array
    {
        $this->errors = [];

        $customerId = $request->getInput('customer_id');
        $serviceId = $request->getInput('service_id');
        $appointmentDate = $request->getInput('appointment_date');
        $startTime = $request->getInput('start_time');
        $endTime = $request->getInput('end_time');
        $purpose = $request->getInput('purpose');
        $description = $request->getInput('description');
        $assignedUserId = $request->getInput('assigned_user_id');

        // Required fields
        if (!$customerId || !is_numeric($customerId) || (int) $customerId <= 0) {
            $this->errors['customer_id'][] = 'Please select a valid customer';
        }
        if (!$serviceId || !is_numeric($serviceId) || (int) $serviceId <= 0) {
            $this->errors['service_id'][] = 'Please select a valid service';
        }
        if ($assignedUserId !== null && $assignedUserId !== '' && (!is_numeric($assignedUserId) || (int) $assignedUserId <= 0)) {
            $this->errors['assigned_user_id'][] = 'Invalid worker ID';
        }
        if (!$appointmentDate) {
            $this->errors['appointment_date'][] = 'Appointment date is required';
        } elseif (!$this->isValidDate($appointmentDate)) {
            $this->errors['appointment_date'][] = 'Invalid date format (use YYYY-MM-DD)';
        } elseif (!$this->isFutureDate($appointmentDate)) {
            $this->errors['appointment_date'][] = 'Appointment date cannot be in the past';
        }
        if (!$startTime) {
            $this->errors['start_time'][] = 'Start time is required';
        } elseif (!$this->isValidTime($startTime)) {
            $this->errors['start_time'][] = 'Invalid start time format (use HH:MM:SS)';
        }
        if (!$endTime) {
            $this->errors['end_time'][] = 'End time is required';
        } elseif (!$this->isValidTime($endTime)) {
            $this->errors['end_time'][] = 'Invalid end time format (use HH:MM:SS)';
        }
        if (!$purpose || trim($purpose) === '') {
            $this->errors['purpose'][] = 'Purpose is required';
        } elseif (strlen($purpose) > 200) {
            $this->errors['purpose'][] = 'Purpose must not exceed 200 characters';
        }

        // End time must be after start time
        if ($startTime && $endTime && $this->isValidTime($startTime) && $this->isValidTime($endTime)) {
            if ($endTime <= $startTime) {
                $this->errors['end_time'][] = 'End time must be later than start time';
            }
        }

        // Description length
        if ($description !== null && strlen($description) > 65535) {
            $this->errors['description'][] = 'Description is too long';
        }

        return $this->errors;
    }

    /**
     * Validate appointment status update data.
     */
    public function validateStatusUpdate(string $status): array
    {
        $this->errors = [];

        $validStatuses = ['PENDING', 'CONFIRMED', 'REJECTED', 'RESCHEDULE_REQUESTED', 'CANCELLED', 'COMPLETED', 'NO_SHOW'];

        if (!$status || !in_array($status, $validStatuses, true)) {
            $this->errors['status'][] = 'Invalid status. Must be one of: ' . implode(', ', $validStatuses);
        }

        return $this->errors;
    }

    /**
     * Validate a date/time slot for availability checks.
     * Same rules as booking: real calendar date, today-or-future, HH:MM:SS
     * times, and end strictly after start.
     */
    public function validateSlot(string $date, string $startTime, string $endTime): array
    {
        $this->errors = [];

        if (!$this->isValidDate($date)) {
            $this->errors['appointment_date'][] = 'Invalid date format (use YYYY-MM-DD)';
        } elseif (!$this->isFutureDate($date)) {
            $this->errors['appointment_date'][] = 'Appointment date cannot be in the past';
        }

        if (!$this->isValidTime($startTime)) {
            $this->errors['start_time'][] = 'Invalid start time format (use HH:MM:SS)';
        }
        if (!$this->isValidTime($endTime)) {
            $this->errors['end_time'][] = 'Invalid end time format (use HH:MM:SS)';
        }

        if ($this->isValidTime($startTime) && $this->isValidTime($endTime) && $endTime <= $startTime) {
            $this->errors['end_time'][] = 'End time must be later than start time';
        }

        return $this->errors;
    }

    /**
     * Validate reschedule data.
     */
    public function validateReschedule(Request $request): array
    {
        $this->errors = [];

        $appointmentDate = $request->getInput('appointment_date');
        $startTime = $request->getInput('start_time');
        $endTime = $request->getInput('end_time');

        if (!$appointmentDate || !$this->isValidDate($appointmentDate)) {
            $this->errors['appointment_date'][] = 'Valid appointment date is required';
        } elseif (!$this->isFutureDate($appointmentDate)) {
            $this->errors['appointment_date'][] = 'Appointment date cannot be in the past';
        }
        if (!$startTime || !$this->isValidTime($startTime)) {
            $this->errors['start_time'][] = 'Valid start time is required';
        }
        if (!$endTime || !$this->isValidTime($endTime)) {
            $this->errors['end_time'][] = 'Valid end time is required';
        }

        if ($startTime && $endTime && $this->isValidTime($startTime) && $this->isValidTime($endTime)) {
            if ($endTime <= $startTime) {
                $this->errors['end_time'][] = 'End time must be later than start time';
            }
        }

        return $this->errors;
    }

    /**
     * Validate service data.
     */
    public function validateService(Request $request): array
    {
        $this->errors = [];

        $name = $request->getInput('service_name');
        $duration = $request->getInput('duration_minutes');
        $description = $request->getInput('description');

        if (!$name || trim($name) === '') {
            $this->errors['service_name'][] = 'Service name is required';
        } elseif (strlen($name) > 100) {
            $this->errors['service_name'][] = 'Service name must not exceed 100 characters';
        }
        if (!$duration || !is_numeric($duration) || (int) $duration <= 0) {
            $this->errors['duration_minutes'][] = 'Duration must be a positive number';
        }
        if ($description !== null && strlen($description) > 65535) {
            $this->errors['description'][] = 'Description is too long';
        }

        return $this->errors;
    }

    /**
     * Validate partial service updates.
     */
    public function validateServiceUpdate(Request $request): array
    {
        $this->errors = [];

        if ($request->hasInput('service_name')) {
            $name = $request->getInput('service_name');

            if (!is_string($name) || trim($name) === '') {
                $this->errors['service_name'][] = 'Service name is required';
            } elseif (strlen($name) > 100) {
                $this->errors['service_name'][] = 'Service name must not exceed 100 characters';
            }
        }

        if ($request->hasInput('duration_minutes')) {
            $duration = $request->getInput('duration_minutes');

            if (!is_numeric($duration) || (int) $duration <= 0) {
                $this->errors['duration_minutes'][] = 'Duration must be a positive number';
            }
        }

        if ($request->hasInput('description')) {
            $description = $request->getInput('description');

            if ($description !== null && (!is_string($description) || strlen($description) > 65535)) {
                $this->errors['description'][] = 'Description is invalid or too long';
            }
        }

        if ($request->hasInput('is_active')) {
            $active = $request->getInput('is_active');

            if (!in_array($active, [true, false, 0, 1, '0', '1'], true)) {
                $this->errors['is_active'][] = 'Active status must be true or false';
            }
        }

        if (
            !$request->hasInput('service_name') &&
            !$request->hasInput('duration_minutes') &&
            !$request->hasInput('description') &&
            !$request->hasInput('is_active')
        ) {
            $this->errors['general'][] = 'At least one field must be provided';
        }

        return $this->errors;
    }


    /**
     * Check if a string is a valid date (YYYY-MM-DD).
     */
    private function isValidDate(string $date): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

    /**
     * Check if a date is today or in the future.
     */
    private function isFutureDate(string $date): bool
    {
        $today = (new \DateTime())->format('Y-m-d');
        return $date >= $today;
    }

    /**
     * Check if a string is a valid time (HH:MM:SS).
     */
    private function isValidTime(string $time): bool
    {
        $t = \DateTime::createFromFormat('H:i:s', $time);
        return $t !== false && $t->format('H:i:s') === $time;
    }

    public function hasErrors(): bool
    {
        return count($this->errors) > 0;
    }
}
