<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Core\Database;
use Doctrine\DBAL\Exception as DBALException;

use App\Repositories\UserRepository;
use App\Services\DatabaseRateLimiter;
use App\Services\EmailVerificationService;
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

        // Per-IP attempt cap, checked before credential verification so
        // distributed guessing is throttled without revealing account existence.
        if (!$this->rateLimiter()->attempt(
            'login_ip',
            $this->clientIp(),
            $this->envInt('AUTH_LOGIN_IP_MAX', 30),
            $this->envInt('AUTH_LOGIN_IP_WINDOW', 300)
        )) {
            $this->tooManyRequests($this->envInt('AUTH_LOGIN_IP_WINDOW', 300));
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
                // Count only failed attempts per username; the counter is
                // cleared on successful login below. Applied identically for
                // unknown usernames so account existence is not revealed.
                $failWindow = $this->envInt('AUTH_LOGIN_FAIL_WINDOW', 900);
                if (!$this->rateLimiter()->attempt(
                    'login_fail',
                    $this->loginKey($username),
                    $this->envInt('AUTH_LOGIN_FAIL_MAX', 5),
                    $failWindow
                )) {
                    $this->tooManyRequests($failWindow);
                    return;
                }

                $this->response->error(
                    'Invalid credentials',
                    Response::UNAUTHORIZED
                );
                return;
            }

            // Successful login resets the failed-attempt counter.
            $this->rateLimiter()->clear('login_fail', $this->loginKey($username));

            // Deactivated accounts cannot log in, regardless of role.
            if ($user['account_status'] === 'INACTIVE') {
                $this->response->error(
                    'Your account has been deactivated. Please contact the administrator for assistance.',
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
        // Per-IP registration cap to restrict automated account creation.
        $regWindow = $this->envInt('AUTH_REGISTER_IP_WINDOW', 3600);
        if (!$this->rateLimiter()->attempt(
            'register_ip',
            $this->clientIp(),
            $this->envInt('AUTH_REGISTER_IP_MAX', 10),
            $regWindow
        )) {
            $this->tooManyRequests($regWindow);
            return;
        }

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

        // bcrypt silently truncates input beyond 72 bytes; reject instead of
        // creating a password whose tail is ignored.
        if (strlen($password) > 72) {
            $this->response->error(
                'Password must not exceed 72 bytes',
                Response::UNPROCESSABLE_ENTITY
            );
            return;
        }

        if (!is_string($fullName) || strlen($fullName) > 100
            || !is_string($username) || strlen($username) > 50
            || (is_string($email) && $email !== '' && strlen($email) > 100)
            || (is_string($phoneNumber) && $phoneNumber !== '' && strlen($phoneNumber) > 20)) {
            $this->response->error(
                'One or more fields exceed the maximum allowed length',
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

            $userId = (int) $conn->lastInsertId('users_user_id_seq');

            // Send a real email-verification link when an email was provided.
            // Best-effort: registration still succeeds if SMTP is unavailable,
            // and the response honestly reports whether the email was sent.
            $verificationEmailSent = false;
            if (is_string($email) && trim($email) !== '') {
                try {
                    $verificationEmailSent = (new EmailVerificationService())->sendForUser($userId);
                } catch (\Throwable $e) {
                    error_log('CraftFlow verification email dispatch failed.');
                }
            }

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
                'verification_email_sent' => $verificationEmailSent,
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

    if (strlen($newPassword) < 6 || strlen($newPassword) > 72) {
        $this->response->error(
            'New password must be between 6 and 72 bytes',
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
        }

        $this->app->clearUser();

        // Fully destroy the session so the session ID cannot be reused.
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        // Expire the session cookie using the same parameters it was set with.
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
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

    /**
     * Shared file-based rate limiter (same implementation used by
     * PasswordResetService). Fails open if storage is unavailable.
     */
    private function rateLimiter(): DatabaseRateLimiter
    {
        return new DatabaseRateLimiter(Database::getConnection());
    }

    /**
     * Client IP from the connection only. X-Forwarded-For is intentionally
     * ignored because it is client-controllable unless a trusted proxy
     * overwrites it.
     */
    private function clientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && $ip !== '' ? $ip : 'unknown';
    }

    /**
     * Normalize the username used as a rate-limit bucket key.
     */
    private function loginKey(string $username): string
    {
        return mb_strtolower(trim($username));
    }

    private function envInt(string $key, int $default): int
    {
        $value = $_ENV[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        $int = filter_var($value, FILTER_VALIDATE_INT);
        return $int !== false && $int > 0 ? $int : $default;
    }

    private function tooManyRequests(int $retryAfterSeconds): void
    {
        Response::json([
            'success' => false,
            'message' => 'Too many attempts. Please try again later.',
            'errors' => null,
        ], 429, ['Retry-After' => (string) $retryAfterSeconds]);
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
