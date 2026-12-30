<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\PasswordResetTokenRepository;
use App\Repositories\UserRepository;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Handles secure Forgot Password & Password Reset workflows.
 *
 * Security guarantees:
 * - Cryptographically secure 32-byte random tokens (hex encoded)
 * - SHA-256 hash-only storage in password_reset_tokens
 * - 15-minute expiry computed using database NOW()
 * - Single-use tokens; previous unused tokens invalidated on new request and reset
 * - Verified & active email accounts only (no silent auto-verification)
 * - Generic response for unknown, unverified, inactive, and email-throttled requests
 * - Transactional password update + token consumption + audit log
 * - Never logs raw tokens, hashes, passwords, or SMTP credentials
 */
class PasswordResetService
{
    public const TOKEN_TTL_MINUTES = 15;
    public const RATE_LIMIT_WINDOW_SECONDS = 900; // 15 minutes
    public const MAX_REQUESTS_PER_IP = 10;
    public const MAX_REQUESTS_PER_EMAIL = 3;
    public const MIN_PASSWORD_LENGTH = 6;
    public const MAX_PASSWORD_LENGTH = 72;

    public const GENERIC_REQUEST_MESSAGE =
        'If an eligible account exists for this email address, a password reset link will be sent.';

    private Connection $db;
    private UserRepository $userRepo;
    private PasswordResetTokenRepository $tokenRepo;
    private MailTransportInterface $mailer;
    private AuditLogService $auditLog;
    private RateLimiterInterface $rateLimiter;
    private string $appUrl;

    public function __construct(
        ?Connection $db = null,
        ?UserRepository $userRepo = null,
        ?PasswordResetTokenRepository $tokenRepo = null,
        ?MailTransportInterface $mailer = null,
        ?AuditLogService $auditLog = null,
        $rateLimiter = null,
        ?string $appUrl = null
    ) {
        $this->db = $db ?? Database::getConnection();
        $this->userRepo = $userRepo ?? new UserRepository();
        $this->tokenRepo = $tokenRepo ?? new PasswordResetTokenRepository($this->db);
        $this->mailer = $mailer ?? new MailService();
        $this->auditLog = $auditLog ?? new AuditLogService();
        $this->rateLimiter = $rateLimiter ?? new DatabaseRateLimiter($this->db);
        $this->appUrl = $appUrl ?? (string) ($_ENV['APP_URL'] ?? 'http://localhost/CraftFlow');
    }

    /**
     * Request a password reset link for the given email address.
     *
     * @throws InvalidArgumentException for invalid email format (422)
     * @throws RuntimeException with code 429 (rate limited) or 503 (email unavailable/failure)
     */
    public function requestReset(string $email, string $clientIp = ''): string
    {
        $normalizedEmail = strtolower(trim($email));

        if (
            $normalizedEmail === '' ||
            strlen($normalizedEmail) > 100 ||
            !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)
        ) {
            throw new InvalidArgumentException('Please enter a valid email address.');
        }

        // Per-IP rate limit (checked before account lookup to prevent enumeration).
        $ipKey = $clientIp !== '' ? $clientIp : 'unknown';
        if (!$this->rateLimiter->attempt(
            'password_reset_ip',
            $ipKey,
            self::MAX_REQUESTS_PER_IP,
            self::RATE_LIMIT_WINDOW_SECONDS
        )) {
            throw new RuntimeException(
                'Too many password reset requests. Please try again later.',
                429
            );
        }

        // Verify mail service configuration before account lookup so unconfigured
        // SMTP cannot leak account existence or falsely report delivery.
        if (!$this->mailer->isConfigured()) {
            throw new RuntimeException(
                'Password reset email delivery is currently unavailable. Please contact the workshop administrator.',
                503
            );
        }

        // Per-email rate limit: return generic success message silently to avoid enumeration.
        if (!$this->rateLimiter->attempt(
            'password_reset_email',
            $normalizedEmail,
            self::MAX_REQUESTS_PER_EMAIL,
            self::RATE_LIMIT_WINDOW_SECONDS
        )) {
            return self::GENERIC_REQUEST_MESSAGE;
        }

        $account = $this->userRepo->findEligibilityByEmail($normalizedEmail);

        if (
            !$account ||
            $account['account_status'] !== 'ACTIVE' ||
            $account['email_verified'] !== 1
        ) {
            return self::GENERIC_REQUEST_MESSAGE;
        }

        $userId = $account['user_id'];

        // Secondary DB-backed per-user rate limit.
        if ($this->tokenRepo->countRecentForUser($userId, self::TOKEN_TTL_MINUTES) >= self::MAX_REQUESTS_PER_EMAIL) {
            return self::GENERIC_REQUEST_MESSAGE;
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $resetUrl = $this->buildResetUrl($rawToken);
        $message = MailService::buildPasswordResetEmail(
            $account['full_name'],
            $resetUrl,
            self::TOKEN_TTL_MINUTES
        );

        $this->db->beginTransaction();

        try {
            $this->tokenRepo->invalidateUnusedForUser($userId);
            $this->tokenRepo->create($userId, $tokenHash, self::TOKEN_TTL_MINUTES);

            $sent = $this->mailer->send(
                $account['email'],
                $account['full_name'],
                $message['subject'],
                $message['html'],
                $message['text']
            );

            if (!$sent) {
                if ($this->db->isTransactionActive()) {
                    $this->db->rollBack();
                }

                throw new RuntimeException(
                    'Unable to send the password reset email right now. Please try again later.',
                    503
                );
            }

            $this->auditLog->record(
                $userId,
                'PASSWORD_RESET_REQUEST',
                'user',
                $userId
            );

            $this->db->commit();
        } catch (RuntimeException $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        } catch (Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            error_log('CraftFlow password reset request failed.');
            throw new RuntimeException(
                'Unable to process your password reset request right now. Please try again later.',
                503
            );
        }

        return self::GENERIC_REQUEST_MESSAGE;
    }

    /**
     * Validate a raw reset token without consuming it or exposing account details.
     *
     * @throws InvalidArgumentException when the token is invalid, expired, used, or ineligible.
     */
    public function validateToken(string $rawToken): bool
    {
        $token = trim($rawToken);
        if (!$this->isValidTokenFormat($token)) {
            throw new InvalidArgumentException('This password reset link is invalid. Please request a new one.');
        }

        $tokenHash = hash('sha256', $token);
        $record = $this->tokenRepo->findByTokenHash($tokenHash);

        $this->assertRecordUsable($record);

        return true;
    }

    /**
     * Validate token + new password, update password hash, consume all user reset tokens,
     * and write an audit log entry inside a single database transaction.
     *
     * @throws InvalidArgumentException for invalid token or password policy failure.
     */
    public function resetPassword(string $rawToken, mixed $newPassword, mixed $confirmPassword): int
    {
        $token = trim($rawToken);
        if (!$this->isValidTokenFormat($token)) {
            throw new InvalidArgumentException('This password reset link is invalid. Please request a new one.');
        }

        $this->validateNewPassword($newPassword, $confirmPassword);

        $tokenHash = hash('sha256', $token);

        $this->db->beginTransaction();

        try {
            $record = $this->tokenRepo->findByTokenHashForUpdate($tokenHash);
            $this->assertRecordUsable($record);

            $userId = (int) $record['user_id'];
            $tokenId = (int) $record['token_id'];

            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

            if (!$this->userRepo->updatePassword($userId, $passwordHash)) {
                throw new RuntimeException('Unable to update password.');
            }

            if (!$this->tokenRepo->markUsed($tokenId)) {
                throw new InvalidArgumentException('This password reset link has already been used. Please request a new one.');
            }

            // Invalidate any other outstanding reset tokens for this account.
            $this->tokenRepo->invalidateUnusedForUser($userId);

            $this->auditLog->record(
                $userId,
                'PASSWORD_RESET_COMPLETE',
                'user',
                $userId
            );

            $this->db->commit();

            return $userId;
        } catch (Throwable $e) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Build the password reset link pointing to the frontend reset interface.
     */
    public function buildResetUrl(string $rawToken): string
    {
        return rtrim($this->appUrl, '/') . '/frontend/pages/index.html?token=' . rawurlencode($rawToken);
    }

    private function isValidTokenFormat(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    private function assertRecordUsable(?array $record): void
    {
        if (!$record) {
            throw new InvalidArgumentException('This password reset link is invalid. Please request a new one.');
        }

        if ($record['used_at'] !== null) {
            throw new InvalidArgumentException('This password reset link has already been used. Please request a new one.');
        }

        if ((int) ($record['is_expired'] ?? 1) === 1) {
            throw new InvalidArgumentException('This password reset link has expired. Please request a new one.');
        }

        if (($record['account_status'] ?? '') !== 'ACTIVE' || (int) ($record['email_verified'] ?? 0) !== 1) {
            throw new InvalidArgumentException('This account is not eligible for password reset.');
        }
    }

    private function validateNewPassword(mixed $newPassword, mixed $confirmPassword): void
    {
        if (!is_string($newPassword) || !is_string($confirmPassword) || $newPassword === '' || $confirmPassword === '') {
            throw new InvalidArgumentException('New password and confirmation are required.');
        }

        if (trim($newPassword) === '') {
            throw new InvalidArgumentException('Password cannot contain only whitespace.');
        }

        if ($newPassword !== $confirmPassword) {
            throw new InvalidArgumentException('Passwords do not match.');
        }

        if (strlen($newPassword) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException(
                'Password must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters.'
            );
        }

        if (strlen($newPassword) > self::MAX_PASSWORD_LENGTH) {
            throw new InvalidArgumentException(
                'Password must not exceed ' . self::MAX_PASSWORD_LENGTH . ' characters.'
            );
        }
    }
}
