<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Services\AuditLogService;
use App\Services\EmailVerificationService;
use Throwable;

class ProfileController extends Controller
{
    private UserRepository $userRepo;
    private AuditLogService $audit;
    private EmailVerificationService $verification;

    public function __construct($app, $request, $response, ?array $user = null)
    {
        parent::__construct($app, $request, $response, $user);
        $this->userRepo = new UserRepository();
        $this->audit = new AuditLogService();
        $this->verification = new EmailVerificationService();
    }

    /**
     * PUT /api/profile — any authenticated user updates their own
     * full_name, email and phone_number. Authentication fields
     * (username, password, role, account_status) cannot be changed here.
     */
    public function update(): void
    {
        if (!$this->isAuthenticated()) {
            $this->response->error('Authentication required', Response::UNAUTHORIZED);
            return;
        }

        $userId = $this->getUserId();
        $body = $this->request->body;

        try {
            $current = $this->userRepo->findById($userId);
            if (!$current) {
                $this->response->error('Account not found', Response::NOT_FOUND);
                return;
            }

            // Only fields present in the body are updated; omitted keys keep
            // their current values so partial updates cannot wipe data.
            $fullName = array_key_exists('full_name', $body)
                ? trim((string) $body['full_name'])
                : (string) $current->fullName;
            if ($fullName === '' || strlen($fullName) > 100) {
                $this->response->error('Full name is required (max 100 characters)', Response::UNPROCESSABLE_ENTITY);
                return;
            }

            $email = array_key_exists('email', $body)
                ? trim((string) ($body['email'] ?? ''))
                : (string) ($current->email ?? '');
            if ($email === '') {
                $email = null;
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
                $this->response->error('A valid email address is required', Response::UNPROCESSABLE_ENTITY);
                return;
            }

            $phone = array_key_exists('phone_number', $body)
                ? trim((string) ($body['phone_number'] ?? ''))
                : (string) ($current->phoneNumber ?? '');
            if ($phone === '') {
                $phone = null;
            } elseif (strlen($phone) > 20) {
                $this->response->error('Phone number cannot exceed 20 characters', Response::UNPROCESSABLE_ENTITY);
                return;
            }

            if ($email !== null && $this->userRepo->existsByEmail($email, $userId)) {
                $this->response->error('That email address is already in use', Response::UNPROCESSABLE_ENTITY);
                return;
            }

            $emailChanged = $email !== $current->email;

            $this->userRepo->updateProfile($userId, $fullName, $email, $phone);

            if ($emailChanged) {
                $this->userRepo->markEmailUnverified($userId);
            }

            $this->audit->record($userId, 'UPDATE', 'profile', $userId);

            // Keep the session snapshot in sync so /auth/me reflects the change.
            if (isset($_SESSION['user'])) {
                $_SESSION['user']['full_name'] = $fullName;
                $_SESSION['user']['email'] = $email;
                $_SESSION['user']['phone_number'] = $phone;
            }

            // Best-effort verification email for the new address.
            $verificationSent = false;
            if ($emailChanged && $email !== null) {
                $verificationSent = $this->verification->sendForUser($userId);
            }

            $updated = $this->userRepo->findById($userId);

            $this->response->success([
                'user' => $updated ? $updated->toArray() : null,
                'verification_email_sent' => $verificationSent,
            ], 'Profile updated');
        } catch (Throwable $e) {
            error_log('Profile update error: ' . $e->getMessage());
            $this->response->error('Unable to update profile', Response::INTERNAL_SERVER_ERROR);
        }
    }
}
