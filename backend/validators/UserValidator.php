<?php

declare(strict_types=1);

namespace App\Validators;

use App\Core\Request;

/**
 * User Validator
 *
 * Validates user/worker/customer account input data.
 */
class UserValidator
{
    /** @var array<string, string[]> Validation errors keyed by field */
    private array $errors = [];

    public function validateCreate(Request $request): array
    {
        $this->errors = [];

        $fullName = $request->getInput('full_name');
        $username = $request->getInput('username');
        $email = $request->getInput('email');
        $phoneNumber = $request->getInput('phone_number');
        $password = $request->getInput('password');
        $role = $request->getInput('role', 'CUSTOMER');
        $accountStatus = $request->getInput('account_status', 'ACTIVE');

        if (!$fullName || trim($fullName) === '') {
            $this->errors['full_name'][] = 'Full name is required';
        } elseif (strlen($fullName) > 100) {
            $this->errors['full_name'][] = 'Full name must not exceed 100 characters';
        }

        if (!$username || trim($username) === '') {
            $this->errors['username'][] = 'Username is required';
        } elseif (strlen($username) > 50) {
            $this->errors['username'][] = 'Username must not exceed 50 characters';
        }

        if (!$password || strlen($password) < 6) {
            $this->errors['password'][] = 'Password must be at least 6 characters';
        } elseif (strlen($password) > 72) {
            $this->errors['password'][] = 'Password must not exceed 72 bytes';
        }

        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->errors['email'][] = 'Invalid email format';
        } elseif (is_string($email) && strlen($email) > 100) {
            $this->errors['email'][] = 'Email must not exceed 100 characters';
        }

        if (is_string($phoneNumber) && strlen($phoneNumber) > 20) {
            $this->errors['phone_number'][] = 'Phone number must not exceed 20 characters';
        }

        if (!in_array($role, ['CUSTOMER', 'WORKER', 'MANAGER'], true)) {
            $this->errors['role'][] = 'Invalid role';
        }

        if (!in_array($accountStatus, ['ACTIVE', 'INACTIVE'], true)) {
            $this->errors['account_status'][] = 'Invalid account status';
        }

        return $this->errors;
    }

    public function validateUpdate(Request $request): array
    {
        $this->errors = [];

        $fullName = $request->getInput('full_name');
        $username = $request->getInput('username');
        $email = $request->getInput('email');
        $role = $request->getInput('role');
        $accountStatus = $request->getInput('account_status');
        $phoneNumber = $request->getInput('phone_number');

        if ($phoneNumber !== null && strlen((string) $phoneNumber) > 20) {
            $this->errors['phone_number'][] = 'Phone number must not exceed 20 characters';
        }

        if ($fullName !== null && trim($fullName) === '') {
            $this->errors['full_name'][] = 'Full name cannot be empty';
        } elseif (is_string($fullName) && strlen($fullName) > 100) {
            $this->errors['full_name'][] = 'Full name must not exceed 100 characters';
        }

        if ($username !== null && trim($username) === '') {
            $this->errors['username'][] = 'Username cannot be empty';
        } elseif (is_string($username) && strlen($username) > 50) {
            $this->errors['username'][] = 'Username must not exceed 50 characters';
        }

        if ($email !== null && $email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->errors['email'][] = 'Invalid email format';
        } elseif (is_string($email) && strlen($email) > 100) {
            $this->errors['email'][] = 'Email must not exceed 100 characters';
        }

        if ($role !== null && !in_array($role, ['CUSTOMER', 'WORKER', 'MANAGER'], true)) {
            $this->errors['role'][] = 'Invalid role';
        }

        if ($accountStatus !== null && !in_array($accountStatus, ['ACTIVE', 'INACTIVE'], true)) {
            $this->errors['account_status'][] = 'Invalid account status';
        }

        return $this->errors;
    }

    public function hasErrors(): bool
    {
        return count($this->errors) > 0;
    }
}
