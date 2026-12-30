<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\UserRepository;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Throwable;

/**
 * Handles email verification for newly registered accounts.
 *
 * Security guarantees:
 * - Cryptographically secure 32-byte random tokens (hex encoded)
 * - SHA-256 hash-only storage on users.email_verification_token_hash
 * - Expiry enforced via users.email_verification_expires (DB NOW())
 * - Single-use: token fields are cleared when email_verified is set
 * - Generic responses for resend requests (no account enumeration)
 * - Rate-limited resend via the shared file-based RateLimiter
 * - Never logs raw tokens, hashes, or SMTP credentials
 */
class EmailVerificationService
{
    public const TOKEN_TTL_HOURS = 24;
    public const RATE_LIMIT_WINDOW_SECONDS = 3600; // 1 hour
    public const MAX_SENDS_PER_IP = 10;
    public const MAX_SENDS_PER_EMAIL = 3;

    public const GENERIC_RESEND_MESSAGE =
        'If an eligible account exists for this email address, a verification link will be sent.';

    private Connection $db;
    private UserRepository $userRepo;
    private MailTransportInterface $mailer;
    private AuditLogService $auditLog;
    private RateLimiterInterface $rateLimiter;
    private string $appUrl;

    public function __construct(
        ?Connection $db = null,
        ?UserRepository $userRepo = null,
        ?MailTransportInterface $mailer = null,
        ?AuditLogService $auditLog = null,
        $rateLimiter = null,
        ?string $appUrl = null
    ) {
        $this->db = $db ?? Database::getConnection();
        $this->userRepo = $userRepo ?? new UserRepository();
        $this->mailer = $mailer ?? new MailService();
        $this->auditLog = $auditLog ?? new AuditLogService();
        $this->rateLimiter = $rateLimiter ?? new DatabaseRateLimiter($this->db);
        $this->appUrl = $appUrl ?? (string) ($_ENV['APP_URL'] ?? 'http://localhost/CraftFlow');
    }

    /**
     * Generate a verification token and send the verification email for a user.
     * Used right after registration. Returns true only when the email was
     * actually handed to the mail transport; false when skipped or failed.
     */
    public function sendForUser(int $userId): bool
    {
        $account = $this->userRepo->findEligibilityForVerification($userId);

        if (
            !$account ||
            $account['account_status'] !== 'ACTIVE' ||
            $account['email_verified'] === 1 ||
            trim((string) $account['email']) === ''
        ) {
            return false;
        }

        if (!$this->mailer->isConfigured()) {
            return false;
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $verifyUrl = $this->buildVerificationUrl($rawToken);
        $message = MailService::buildVerificationEmail(
            $account['full_name'],
            $verifyUrl,
            self::TOKEN_TTL_HOURS
        );

        if (!$this->userRepo->storeEmailVerificationToken($userId, $tokenHash, self::TOKEN_TTL_HOURS)) {
            return false;
        }

        $sent = $this->mailer->send(
            $account['email'],
            $account['full_name'],
            $message['subject'],
            $message['html'],
            $message['text']
        );

        if (!$sent) {
            // Do not leave a live token for an email that was never delivered.
            $this->userRepo->clearEmailVerificationToken($userId);
            return false;
        }

        return true;
    }

    /**
     * Request a verification email resend. Always returns the generic message
     * so account existence and verification state are not revealed.
     */
    public function requestResend(string $email, string $clientIp = ''): string
    {
        $normalizedEmail = strtolower(trim($email));

        if (
            $normalizedEmail === '' ||
            strlen($normalizedEmail) > 100 ||
            !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)
        ) {
            throw new InvalidArgumentException('Please enter a valid email address.');
        }

        $ipKey = $clientIp !== '' ? $clientIp : 'unknown';
        if (!$this->rateLimiter->attempt(
            'email_verify_ip',
            $ipKey,
            self::MAX_SENDS_PER_IP,
            self::RATE_LIMIT_WINDOW_SECONDS
        )) {
            throw new \RuntimeException(
                'Too many verification requests. Please try again later.',
                429
            );
        }

        if (!$this->rateLimiter->attempt(
            'email_verify_email',
            $normalizedEmail,
            self::MAX_SENDS_PER_EMAIL,
            self::RATE_LIMIT_WINDOW_SECONDS
        )) {
            return self::GENERIC_RESEND_MESSAGE;
        }

        $account = $this->userRepo->findEligibilityByEmail($normalizedEmail);

        if (
            !$account ||
            $account['account_status'] !== 'ACTIVE' ||
            $account['email_verified'] === 1
        ) {
            return self::GENERIC_RESEND_MESSAGE;
        }

        $this->sendForUser($account['user_id']);

        return self::GENERIC_RESEND_MESSAGE;
    }

    /**
     * Verify a raw verification token and mark the account's email verified.
     *
     * @throws InvalidArgumentException for invalid, expired, or ineligible tokens.
     */
    public function verify(string $rawToken): void
    {
        $token = trim($rawToken);
        if (!$this->isValidTokenFormat($token)) {
            throw new InvalidArgumentException('This verification link is invalid. Please request a new one.');
        }

        $record = $this->userRepo->findByVerificationTokenHash(hash('sha256', $token));

        if (!$record) {
            throw new InvalidArgumentException('This verification link is invalid. Please request a new one.');
        }

        if ($record['is_expired'] === 1) {
            throw new InvalidArgumentException('This verification link has expired. Please request a new one.');
        }

        if ($record['email_verified'] === 1) {
            throw new InvalidArgumentException('This email address has already been verified.');
        }

        if (!$this->userRepo->markEmailVerified($record['user_id'])) {
            throw new \RuntimeException('Unable to verify the email address right now.');
        }

        try {
            $this->auditLog->record($record['user_id'], 'EMAIL_VERIFY', 'user', $record['user_id']);
        } catch (Throwable $e) {
            error_log('CraftFlow verification audit log failed.');
        }
    }

    /**
     * Build the verification link pointing to the frontend auth portal.
     */
    public function buildVerificationUrl(string $rawToken): string
    {
        return rtrim($this->appUrl, '/') . '/frontend/pages/index.html?verify_token=' . rawurlencode($rawToken);
    }

    private function isValidTokenFormat(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }
}
