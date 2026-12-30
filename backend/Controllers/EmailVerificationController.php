<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\EmailVerificationService;

/**
 * Email Verification Controller
 *
 * Handles public email-verification token confirmation and resend requests.
 */
class EmailVerificationController extends Controller
{
    private EmailVerificationService $service;

    public function __construct(
        \App\Core\Application $app,
        \App\Core\Request $request,
        \App\Core\Response $response,
        ?array $user = null
    ) {
        parent::__construct($app, $request, $response, $user);
        $this->service = new EmailVerificationService();
    }

    /**
     * POST /api/auth/verify-email - Confirm a verification token.
     */
    public function verify(): void
    {
        $token = $this->input('token');

        if (!is_string($token) || trim($token) === '') {
            $this->response->error(
                'This verification link is invalid. Please request a new one.',
                Response::UNPROCESSABLE_ENTITY
            );
            return;
        }

        try {
            $this->service->verify($token);
            $this->response->success(null, 'Your email address has been verified. You can now sign in.');
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::BAD_REQUEST);
        } catch (\Throwable $e) {
            error_log('CraftFlow email verification error.');
            $this->response->error(
                'Unable to verify your email right now. Please try again later.',
                Response::INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * POST /api/auth/resend-verification - Resend a verification email.
     */
    public function resend(): void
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
            $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            $message = $this->service->requestResend($email, $clientIp);
            $this->response->success(null, $message);
        } catch (\InvalidArgumentException $e) {
            $this->response->error($e->getMessage(), Response::UNPROCESSABLE_ENTITY);
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            $status = $code === 429 ? 429 : Response::INTERNAL_SERVER_ERROR;
            $this->response->error($e->getMessage(), $status);
        } catch (\Throwable $e) {
            error_log('CraftFlow resend-verification error.');
            $this->response->error(
                'Unable to process your request right now.',
                Response::INTERNAL_SERVER_ERROR
            );
        }
    }
}
