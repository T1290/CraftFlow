<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Repositories\PasswordResetTokenRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogService;
use App\Services\MailService;
use App\Services\MailTransportInterface;
use App\Services\PasswordResetService;
use App\Services\RateLimiter;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for PasswordResetService, MailService, and RateLimiter.
 *
 * Uses in-memory fakes and an isolated temporary rate-limit directory.
 * Never connects to any database and never sends real emails.
 */
final class PasswordResetServiceTest extends TestCase
{
    private string $tempDir;

    /** @var array<int, array{user_id:int, full_name:string, email:string, account_status:string, email_verified:int, password_hash:string}> */
    private array $users = [];

    /** @var array<int, array{token_id:int, user_id:int, token_hash:string, expires_at_ts:int, used_at:?string}> */
    private array $tokens = [];

    /** @var array<int, array{user_id:int, action:string, entity_type:string, entity_id:int}> */
    private array $auditLogs = [];

    /** @var array<int, array{to:string, name:string, subject:string, html:string, text:string}> */
    private array $sentEmails = [];

    private int $txCommits = 0;
    private int $txRollbacks = 0;
    private bool $txActive = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/craftflow_pr_test_' . bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0770, true);

        $this->users = [
            1 => [
                'user_id' => 1,
                'full_name' => 'Verified User',
                'email' => 'verified@example.test',
                'account_status' => 'ACTIVE',
                'email_verified' => 1,
                'password_hash' => password_hash('OldPass123!', PASSWORD_DEFAULT),
            ],
            2 => [
                'user_id' => 2,
                'full_name' => 'Unverified User',
                'email' => 'unverified@example.test',
                'account_status' => 'ACTIVE',
                'email_verified' => 0,
                'password_hash' => password_hash('OldPass123!', PASSWORD_DEFAULT),
            ],
            3 => [
                'user_id' => 3,
                'full_name' => 'Inactive User',
                'email' => 'inactive@example.test',
                'account_status' => 'INACTIVE',
                'email_verified' => 1,
                'password_hash' => password_hash('OldPass123!', PASSWORD_DEFAULT),
            ],
        ];
        $this->tokens = [];
        $this->auditLogs = [];
        $this->sentEmails = [];
        $this->txCommits = 0;
        $this->txRollbacks = 0;
        $this->txActive = false;
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            foreach (glob($this->tempDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tempDir);
        }
        parent::tearDown();
    }

    public function test_valid_verified_email_stores_sha256_hash_and_sends_email_and_audits(): void
    {
        $service = $this->makeService(mailerConfigured: true, mailerSucceeds: true);

        $message = $service->requestReset('verified@example.test', '127.0.0.1');

        self::assertSame(PasswordResetService::GENERIC_REQUEST_MESSAGE, $message);
        self::assertCount(1, $this->sentEmails);
        self::assertCount(1, $this->tokens);
        self::assertSame(1, $this->txCommits);
        self::assertSame(0, $this->txRollbacks);

        $rawToken = $this->extractTokenFromEmail($this->sentEmails[0]['text']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $rawToken);

        // Verify hash-only storage (raw token must NOT be stored)
        self::assertNotSame($rawToken, $this->tokens[0]['token_hash']);
        self::assertSame(hash('sha256', $rawToken), $this->tokens[0]['token_hash']);

        // Verify email contains both HTML and plain text, CraftFlow branding, expiry, and ignore notice
        self::assertStringContainsString('CraftFlow', $this->sentEmails[0]['html']);
        self::assertStringContainsString('15 minutes', $this->sentEmails[0]['html']);
        self::assertStringContainsString('ignore', strtolower($this->sentEmails[0]['html']));
        self::assertStringContainsString('15 minutes', $this->sentEmails[0]['text']);
        self::assertStringContainsString('ignore', strtolower($this->sentEmails[0]['text']));

        // Verify audit log recorded without sensitive values
        self::assertCount(1, $this->auditLogs);
        self::assertSame('PASSWORD_RESET_REQUEST', $this->auditLogs[0]['action']);
        self::assertSame(1, $this->auditLogs[0]['user_id']);
    }

    public function test_unknown_email_returns_generic_message_without_sending_or_storing(): void
    {
        $service = $this->makeService();

        $message = $service->requestReset('nobody@example.test', '127.0.0.1');

        self::assertSame(PasswordResetService::GENERIC_REQUEST_MESSAGE, $message);
        self::assertCount(0, $this->sentEmails);
        self::assertCount(0, $this->tokens);
        self::assertCount(0, $this->auditLogs);
    }

    public function test_unverified_email_returns_generic_message_and_sends_nothing(): void
    {
        $service = $this->makeService();

        $message = $service->requestReset('unverified@example.test', '127.0.0.1');

        self::assertSame(PasswordResetService::GENERIC_REQUEST_MESSAGE, $message);
        self::assertCount(0, $this->sentEmails);
        self::assertCount(0, $this->tokens);
    }

    public function test_inactive_account_returns_generic_message_and_sends_nothing(): void
    {
        $service = $this->makeService();

        $message = $service->requestReset('inactive@example.test', '127.0.0.1');

        self::assertSame(PasswordResetService::GENERIC_REQUEST_MESSAGE, $message);
        self::assertCount(0, $this->sentEmails);
        self::assertCount(0, $this->tokens);
    }

    public function test_invalid_email_format_is_rejected(): void
    {
        $service = $this->makeService();

        $this->expectException(InvalidArgumentException::class);
        $service->requestReset('not-an-email', '127.0.0.1');
    }

    public function test_unconfigured_smtp_returns_503_before_account_lookup(): void
    {
        $service = $this->makeService(mailerConfigured: false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(503);
        $service->requestReset('verified@example.test', '127.0.0.1');
    }

    public function test_smtp_failure_rolls_back_token_and_returns_503(): void
    {
        $service = $this->makeService(mailerConfigured: true, mailerSucceeds: false);

        try {
            $service->requestReset('verified@example.test', '127.0.0.1');
            self::fail('Expected RuntimeException(503) on SMTP failure.');
        } catch (RuntimeException $e) {
            self::assertSame(503, $e->getCode());
        }

        self::assertSame(1, $this->txRollbacks);
        self::assertSame(0, $this->txCommits);
        self::assertCount(0, $this->auditLogs);
        self::assertCount(0, $this->tokens);
    }

    public function test_multiple_requests_invalidate_previous_unused_tokens(): void
    {
        $service = $this->makeService();

        $service->requestReset('verified@example.test', '127.0.0.1');
        $firstToken = $this->extractTokenFromEmail($this->sentEmails[0]['text']);

        $service->requestReset('verified@example.test', '127.0.0.2');
        $secondToken = $this->extractTokenFromEmail($this->sentEmails[1]['text']);

        self::assertNotSame($firstToken, $secondToken);
        self::assertTrue($service->validateToken($secondToken));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already been used');
        $service->validateToken($firstToken);
    }

    public function test_expired_token_is_rejected(): void
    {
        $service = $this->makeService();
        $service->requestReset('verified@example.test', '127.0.0.1');
        $rawToken = $this->extractTokenFromEmail($this->sentEmails[0]['text']);

        // Force expiration
        $this->tokens[0]['expires_at_ts'] = time() - 1;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('expired');
        $service->validateToken($rawToken);
    }

    public function test_invalid_token_is_rejected(): void
    {
        $service = $this->makeService();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid');
        $service->validateToken('abc123');
    }

    public function test_successful_reset_updates_hash_invalidates_token_and_audits(): void
    {
        $service = $this->makeService();
        $service->requestReset('verified@example.test', '127.0.0.1');
        $rawToken = $this->extractTokenFromEmail($this->sentEmails[0]['text']);

        $userId = $service->resetPassword($rawToken, 'NewStrongPass99!', 'NewStrongPass99!');

        self::assertSame(1, $userId);
        // Old password no longer verifies; new password verifies
        self::assertFalse(password_verify('OldPass123!', $this->users[1]['password_hash']));
        self::assertTrue(password_verify('NewStrongPass99!', $this->users[1]['password_hash']));

        // Audit log contains PASSWORD_RESET_COMPLETE
        self::assertSame('PASSWORD_RESET_COMPLETE', $this->auditLogs[1]['action']);

        // Reusing the same token must fail
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already been used');
        $service->resetPassword($rawToken, 'AnotherPass99!', 'AnotherPass99!');
    }

    public function test_password_mismatch_and_weak_password_are_rejected(): void
    {
        $service = $this->makeService();
        $service->requestReset('verified@example.test', '127.0.0.1');
        $rawToken = $this->extractTokenFromEmail($this->sentEmails[0]['text']);

        try {
            $service->resetPassword($rawToken, 'NewPass123', 'Different123');
            self::fail('Expected mismatch rejection.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('do not match', $e->getMessage());
        }

        try {
            $service->resetPassword($rawToken, '12345', '12345');
            self::fail('Expected weak password rejection.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('at least 6', $e->getMessage());
        }

        // Token must remain usable after validation failures
        self::assertTrue($service->validateToken($rawToken));
    }

    public function test_per_email_rate_limit_silently_suppresses_excess_requests(): void
    {
        $service = $this->makeService();

        for ($i = 0; $i < 5; $i++) {
            $msg = $service->requestReset('verified@example.test', '10.0.0.' . $i);
            self::assertSame(PasswordResetService::GENERIC_REQUEST_MESSAGE, $msg);
        }

        self::assertCount(PasswordResetService::MAX_REQUESTS_PER_EMAIL, $this->sentEmails);
    }

    public function test_per_ip_rate_limit_throws_429(): void
    {
        $service = $this->makeService();

        for ($i = 0; $i < PasswordResetService::MAX_REQUESTS_PER_IP; $i++) {
            $service->requestReset("unknown{$i}@example.test", '192.0.2.55');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(429);
        $service->requestReset('another@example.test', '192.0.2.55');
    }

    public function test_mail_service_escapes_html_in_reset_email_content(): void
    {
        $email = MailService::buildPasswordResetEmail(
            '<script>alert(1)</script>',
            'http://localhost/CraftFlow/frontend/index.html?reset_token=' . str_repeat('a', 64),
            15
        );

        self::assertStringNotContainsString('<script>', $email['html']);
        self::assertStringContainsString('&lt;script&gt;', $email['html']);
    }

    private function extractTokenFromEmail(string $text): string
    {
        $matched = preg_match('/reset_token=([a-f0-9]{64})/', $text, $matches);
        self::assertSame(1, $matched, 'Reset URL token missing from email body.');
        return $matches[1];
    }

    private function makeService(
        bool $mailerConfigured = true,
        bool $mailerSucceeds = true
    ): PasswordResetService {
        $usersRef = &$this->users;
        $tokensRef = &$this->tokens;
        $auditsRef = &$this->auditLogs;
        $emailsRef = &$this->sentEmails;
        $commitsRef = &$this->txCommits;
        $rollbacksRef = &$this->txRollbacks;
        $activeRef = &$this->txActive;

        $conn = new class($commitsRef, $rollbacksRef, $activeRef) extends Connection {
            private $commits;
            private $rollbacks;
            private $active;

            public function __construct(&$commits, &$rollbacks, &$active)
            {
                $this->commits = &$commits;
                $this->rollbacks = &$rollbacks;
                $this->active = &$active;
            }

            public function beginTransaction(): void
            {
                $this->active = true;
            }

            public function commit(): void
            {
                $this->commits++;
                $this->active = false;
            }

            public function rollBack(): void
            {
                $this->rollbacks++;
                $this->active = false;
            }

            public function isTransactionActive(): bool
            {
                return $this->active;
            }
        };

        $userRepo = new class($usersRef) extends UserRepository {
            private $users;

            public function __construct(&$users)
            {
                $this->users = &$users;
            }

            public function findEligibilityByEmail(string $email): ?array
            {
                foreach ($this->users as $u) {
                    if (strtolower($u['email']) === strtolower($email)) {
                        return [
                            'user_id' => $u['user_id'],
                            'full_name' => $u['full_name'],
                            'email' => $u['email'],
                            'account_status' => $u['account_status'],
                            'email_verified' => $u['email_verified'],
                        ];
                    }
                }
                return null;
            }

            public function updatePassword(int $userId, string $passwordHash): bool
            {
                if (!isset($this->users[$userId])) {
                    return false;
                }
                $this->users[$userId]['password_hash'] = $passwordHash;
                return true;
            }
        };

        $tokenRepo = new class($tokensRef, $usersRef, $activeRef) extends PasswordResetTokenRepository {
            private $tokens;
            private $users;
            private $active;
            private array $snapshot = [];

            public function __construct(&$tokens, &$users, &$active)
            {
                $this->tokens = &$tokens;
                $this->users = &$users;
                $this->active = &$active;
            }

            public function create(int $userId, string $tokenHash, int $ttlMinutes = 15): int
            {
                $id = count($this->tokens) + 1;
                $this->tokens[] = [
                    'token_id' => $id,
                    'user_id' => $userId,
                    'token_hash' => $tokenHash,
                    'expires_at_ts' => time() + ($ttlMinutes * 60),
                    'used_at' => null,
                ];
                return $id;
            }

            public function invalidateUnusedForUser(int $userId): int
            {
                $count = 0;
                foreach ($this->tokens as &$tok) {
                    if ($tok['user_id'] === $userId && $tok['used_at'] === null) {
                        $tok['used_at'] = 'used';
                        $count++;
                    }
                }
                return $count;
            }

            public function findByTokenHash(string $tokenHash): ?array
            {
                foreach ($this->tokens as $tok) {
                    if ($tok['token_hash'] === $tokenHash) {
                        $user = $this->users[$tok['user_id']] ?? null;
                        if (!$user) {
                            return null;
                        }
                        return [
                            'token_id' => $tok['token_id'],
                            'user_id' => $tok['user_id'],
                            'expires_at' => date('Y-m-d H:i:s', $tok['expires_at_ts']),
                            'used_at' => $tok['used_at'],
                            'is_expired' => $tok['expires_at_ts'] <= time() ? 1 : 0,
                            'account_status' => $user['account_status'],
                            'email_verified' => $user['email_verified'],
                        ];
                    }
                }
                return null;
            }

            public function findByTokenHashForUpdate(string $tokenHash): ?array
            {
                return $this->findByTokenHash($tokenHash);
            }

            public function markUsed(int $tokenId): bool
            {
                foreach ($this->tokens as &$tok) {
                    if ($tok['token_id'] === $tokenId && $tok['used_at'] === null) {
                        $tok['used_at'] = 'used';
                        return true;
                    }
                }
                return false;
            }

            public function countRecentForUser(int $userId, int $windowMinutes = 15): int
            {
                $cnt = 0;
                foreach ($this->tokens as $tok) {
                    if ($tok['user_id'] === $userId) {
                        $cnt++;
                    }
                }
                return $cnt;
            }
        };

        $mailer = new class($emailsRef, $mailerConfigured, $mailerSucceeds) implements MailTransportInterface {
            private $emails;
            private bool $configured;
            private bool $succeeds;

            public function __construct(&$emails, bool $configured, bool $succeeds)
            {
                $this->emails = &$emails;
                $this->configured = $configured;
                $this->succeeds = $succeeds;
            }

            public function isConfigured(): bool
            {
                return $this->configured;
            }

            public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): bool
            {
                if (!$this->succeeds) {
                    return false;
                }
                $this->emails[] = [
                    'to' => $toEmail,
                    'name' => $toName,
                    'subject' => $subject,
                    'html' => $htmlBody,
                    'text' => $textBody,
                ];
                return true;
            }
        };

        $auditLog = new class($auditsRef) extends AuditLogService {
            private $audits;

            public function __construct(&$audits)
            {
                $this->audits = &$audits;
            }

            public function record(int $userId, string $action, string $entityType, int $entityId): void
            {
                $this->audits[] = [
                    'user_id' => $userId,
                    'action' => $action,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                ];
            }
        };

        $rateLimiter = new RateLimiter($this->tempDir);

        // Wrap rollBack on the fake connection to also discard uncommitted tokens.
        $txConn = new class($commitsRef, $rollbacksRef, $activeRef, $tokensRef) extends Connection {
            private $commits;
            private $rollbacks;
            private $active;
            private $tokens;
            private array $snapshot = [];

            public function __construct(&$commits, &$rollbacks, &$active, &$tokens)
            {
                $this->commits = &$commits;
                $this->rollbacks = &$rollbacks;
                $this->active = &$active;
                $this->tokens = &$tokens;
            }

            public function beginTransaction(): void
            {
                $this->snapshot = $this->tokens;
                $this->active = true;
            }

            public function commit(): void
            {
                $this->commits++;
                $this->active = false;
            }

            public function rollBack(): void
            {
                $this->tokens = $this->snapshot;
                $this->rollbacks++;
                $this->active = false;
            }

            public function isTransactionActive(): bool
            {
                return $this->active;
            }
        };

        return new PasswordResetService(
            $txConn,
            $userRepo,
            $tokenRepo,
            $mailer,
            $auditLog,
            $rateLimiter,
            'http://localhost/CraftFlow'
        );
    }
}
