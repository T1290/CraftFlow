<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Core\Database;
use Doctrine\DBAL\Exception as DBALException;

use App\Repositories\UserRepository;
use App\Services\PasswordResetService;
/**
 * Auth Controller
 *
 * Handles login, registration, logout, and user profile.
 */
class AuthController extends Controller
{
    public function login(): void
    {
        if ($this->isAuthenticated()) {
            $this->response->error(
                'Already logged in',
                Response::BAD_REQUEST
            );
            return;
        }

        $username = $this->input('username');
        $password = $this->input('password');

        if (!$username || !$password) {
            $this->response->error(
                'Username and password are required',
                Response::UNPROCESSABLE_ENTITY
            );
            return;
        }

        try {
            $conn = Database::getConnection();

            $user = $conn->fetchAssociative(
                'SELECT * FROM users
                 WHERE username = ?',
                [$username]
            );

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $this->response->error(
                    'Invalid credentials',
                    Response::UNAUTHORIZED
                );
                return;
            }

            // Check if worker account is deactivated
            if ($user['role'] === 'WORKER' && $user['account_status'] === 'INACTIVE') {
                $this->response->error(
                    'Your account has been deactivated by the workshop administrator. Please contact the administrator for assistance.',
                    Response::FORBIDDEN
                );
                return;
            }

            $userData = [
                'user_id' => (int) $user['user_id'],
                'full_name' => $user['full_name'],
                'username' => $user['username'],
                'role' => $user['role'],
                'account_status' => $user['account_status'],
            ];

            // Regenerate the session ID after successful authentication.
            session_regenerate_id(true);

            $this->app->setUser($userData);

            $this->logAudit(
                (int) $user['user_id'],
                'LOGIN',
                'user',
                (int) $user['user_id']
            );

            $this->response->success([
                'user' => $userData,
                'token' => session_id(),
            ], 'Login successful');

        } catch (DBALException $e) {
            error_log('CraftFlow login database error: ' . $e->getMessage());

            $this->response->error(
                'Login failed',
                Response::INTERNAL_SERVER_ERROR
            );
        }
    }

    public function register(): void
    {
        $fullName = $this->input('full_name');
        $username = $this->input('username');
        $email = $this->input('email');
        $phoneNumber = $this->input('phone_number');
        $password = $this->input('password');
        $confirmPassword = $this->input('confirm_password');
        $role = 'CUSTOMER';

        if (!$fullName || !$username || !$password) {
            $this->response->error(
                'Full name, username, and password are required',
                Response::UNPROCESSABLE_ENTITY
            );
            return;
        }
if (
    !is_string($confirmPassword) ||
    $confirmPassword === ''
) {
    $this->response->error(
        'Password confirmation is required',
        Response::UNPROCESSABLE_ENTITY
    );
    return;
}

if ($password !== $confirmPassword) {
    $this->response->error(
        'Passwords do not match',
        Response::UNPROCESSABLE_ENTITY
    );
    return;
}
        if (strlen($password) < 6) {
            $this->response->error(
                'Password must be at least 6 characters',
                Response::UNPROCESSABLE_ENTITY
            );
            return;
        }

        try {
            $conn = Database::getConnection();

            $existing = $conn->fetchAssociative(
                'SELECT user_id FROM users WHERE username = ?',
                [$username]
            );

            if ($existing) {
                $this->response->error(
                    'Username already exists',
                    Response::UNPROCESSABLE_ENTITY,
                    ['username' => 'Duplicate']
                );
                return;
            }

            if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->response->error(
                    'Please provide a valid email address',
                    Response::UNPROCESSABLE_ENTITY,
                    ['email' => 'Invalid email format']
                );
                return;
            }

            if ($email) {
                $existingEmail = $conn->fetchAssociative(
                    'SELECT user_id FROM users WHERE email = ?',
                    [$email]
                );

                if ($existingEmail) {
                    $this->response->error(
                        'Email already exists',
                        Response::UNPROCESSABLE_ENTITY,
                        ['email' => 'Duplicate']
                    );
                    return;
                }
            }

            $conn->executeStatement(
                'INSERT INTO users
                (full_name, username, email, phone_number, password_hash, role, account_status)
                VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $fullName,
                    $username,
                    $email ?: null,
                    $phoneNumber ?: null,
                    password_hash($password, PASSWORD_DEFAULT),
                    $role,
                    'ACTIVE',
                ]
            );

            $userId = (int) $conn->lastInsertId();

            $this->logAudit(
                $userId,
                'CREATE',
                'user',
                $userId
            );

            $this->response->success([
                'user_id' => $userId,
                'username' => $username,
                'role' => $role,
            ], 'Registration successful', Response::CREATED);

        } catch (DBALException $e) {
            error_log('CraftFlow registration database error: ' . $e->getMessage());

            $this->response->error(
                'Registration failed',
                Response::INTERNAL_SERVER_ERROR
            );
        }
    }
    public function changePassword(): void
{
    if (!$this->isAuthenticated() || !$this->getUserId()) {
        $this->response->error(
            'Authentication required',
            Response::UNAUTHORIZED
        );
        return;
    }

    $currentPassword = $this->input('current_password');
    $newPassword = $this->input('new_password');

    if (
        !is_string($currentPassword) ||
        !is_string($newPassword) ||
        $currentPassword === '' ||
        $newPassword === ''
    ) {
        $this->response->error(
            'Current password and new password are required',
            Response::UNPROCESSABLE_ENTITY
        );
        return;
    }

    if (strlen($newPassword) < 6) {
        $this->response->error(
            'New password must be at least 6 characters',
            Response::UNPROCESSABLE_ENTITY
        );
        return;
    }

    try {
        $repository = new UserRepository();
        $user = $repository->findById($this->getUserId());

        if (!$user || !password_verify(
            $currentPassword,
            $user->passwordHash
        )) {
            $this->response->error(
                'Current password is incorrect',
                Response::UNAUTHORIZED
            );
            return;
        }

        $passwordHash = password_hash(
            $newPassword,
            PASSWORD_DEFAULT
        );

        if (!$repository->updatePassword(
            $this->getUserId(),
            $passwordHash
        )) {
            $this->response->error(
                'Unable to update password',
                Response::INTERNAL_SERVER_ERROR
            );
            return;
        }

        session_regenerate_id(true);

        $this->logAudit(
            $this->getUserId(),
            'UPDATE_PASSWORD',
            'user',
            $this->getUserId()
        );

        $this->response->success(
            null,
            'Password changed successfully'
        );

    } catch (DBALException $e) {
        error_log(
            'CraftFlow password change database error: ' .
            $e->getMessage()
        );

        $this->response->error(
            'Password change failed',
            Response::INTERNAL_SERVER_ERROR
        );
    }
}
    public function logout(): void
    {
        if ($this->isAuthenticated()) {
            $userId = $this->getUserId();

            $this->logAudit(
                $userId,
                'LOGOUT',
                'user',
                $userId ?? 0
            );

            $this->app->clearUser();
        }

        $this->response->success(
            null,
            'Logged out successfully'
        );
    }

    public function forgotPassword(): void
    {
        $email = $this->input('email');

        if (!is_string($email) || trim($email) === '') {
            $this->response->error(
                'Please enter a valid email address.',
                Response::UNPROCESSABLE_ENTITY
            );
            return;
        }

        try {
            $service = new PasswordResetService();
            $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            $message = $service->requestReset($email, $clientIp);

            $this->response->success(null, $message);
        } catch (\InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                Response::UNPROCESSABLE_ENTITY
            );
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            $status = ($code === 429 || $code === 503)
                ? $code
                : Response::INTERNAL_SERVER_ERROR;

            $this->response->error($e->getMessage(), $status);
        } catch (\Throwable $e) {
            error_log('CraftFlow forgot-password error.');
            $this->response->error(
                'Unable to process your password reset request right now.',
                Response::INTERNAL_SERVER_ERROR
            );
        }
    }

    public function validateResetToken(): void
    {
        $token = $this->input('token');

        if (!is_string($token) || trim($token) === '') {
            $this->response->error(
                'This password reset link is invalid. Please request a new one.',
                Response::UNPROCESSABLE_ENTITY
            );
            return;
        }

        try {
            $service = new PasswordResetService();
            $service->validateToken($token);

            $this->response->success(
                ['valid' => true],
                'Reset link is valid.'
            );
        } catch (\InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                Response::BAD_REQUEST
            );
        } catch (\Throwable $e) {
            error_log('CraftFlow reset-token validation error.');
            $this->response->error(
                'Unable to verify the reset link right now.',
                Response::INTERNAL_SERVER_ERROR
            );
        }
    }

    public function resetPassword(): void
    {
        $token = $this->input('token');
        $newPassword = $this->input('new_password');
        $confirmPassword = $this->input('confirm_password');

        if (!is_string($token) || trim($token) === '') {
            $this->response->error(
                'This password reset link is invalid. Please request a new one.',
                Response::UNPROCESSABLE_ENTITY
            );
            return;
        }

        try {
            $service = new PasswordResetService();
            $userId = $service->resetPassword($token, $newPassword, $confirmPassword);

            // If this browser happens to hold an active session for the reset account,
            // clear it so the user must sign in again with the new password.
            if ($this->isAuthenticated() && $this->getUserId() === $userId) {
                session_regenerate_id(true);
                $this->app->clearUser();
            }

            $this->response->success(
                null,
                'Your password has been reset successfully. Please sign in with your new password.'
            );
        } catch (\InvalidArgumentException $e) {
            $this->response->error(
                $e->getMessage(),
                Response::UNPROCESSABLE_ENTITY
            );
        } catch (\Throwable $e) {
            error_log('CraftFlow password reset error.');
            $this->response->error(
                'Unable to reset your password right now.',
                Response::INTERNAL_SERVER_ERROR
            );
        }
    }

    public function me(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error(
                'Authentication required',
                Response::UNAUTHORIZED
            );
            return;
        }

        $this->response->success(
            ['user' => $this->user],
            'User profile retrieved'
        );
    }

    private function logAudit(
        ?int $userId,
        string $action,
        string $entityType,
        int $entityId
    ): void {
        try {
            $conn = Database::getConnection();

            $conn->executeStatement(
                'INSERT INTO audit_logs
                (user_id, action, entity_type, entity_id, ip_address, user_agent)
                VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $userId,
                    $action,
                    $entityType,
                    $entityId,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    $_SERVER['HTTP_USER_AGENT'] ?? null,
                ]
            );

        } catch (\Throwable $e) {
            error_log('Audit log failed: ' . $e->getMessage());
        }
    }
}
