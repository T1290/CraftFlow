<?php

declare(strict_types=1);

namespace Tests\Integration\Services;

use App\Core\Database;
use App\Repositories\UserRepository;
use App\Services\AuditLogService;
use App\Services\EmailVerificationService;
use App\Services\MailTransportInterface;
use App\Services\RateLimiter;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests for EmailVerificationService against craftflow_test.
 *
 * Uses a mock mail transport — never sends real emails.
 * Strictly guarded by tests/bootstrap.php (DATABASE() === 'craftflow_test').
 */
final class EmailVerificationIntegrationTest extends TestCase
{
    private Connection $db;
    private string $tempDir;

    /** @var int[] */
    private array $userIds = [];

    /** @var array<int, array{to:string, text:string}> */
    private array $sentEmails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::getConnection();
        self::assertSame('craftflow_test', $this->db->fetchOne('SELECT DATABASE()'));

        $this->tempDir = sys_get_temp_dir() . '/craftflow_ev_int_' . bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0770, true);
        $this->sentEmails = [];
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->userIds as $userId) {
                $this->db->executeStatement('DELETE FROM audit_logs WHERE user_id = ?', [$userId]);
                $this->db->delete('users', ['user_id' => $userId]);
            }
            if (is_dir($this->tempDir)) {
                foreach (glob($this->tempDir . '/*') ?: [] as $file) {
                    @unlink($file);
                }
                @rmdir($this->tempDir);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function createUser(string $suffix, bool $verified = false, ?string $email = null): int
    {
        $email ??= "ev_{$suffix}@example.test";
        $this->db->insert('users', [
            'full_name' => 'EV Test User',
            'username' => "ev_user_{$suffix}",
            'email' => $email,
            'password_hash' => password_hash('Pass123!', PASSWORD_DEFAULT),
            'role' => 'CUSTOMER',
            'account_status' => 'ACTIVE',
            'email_verified' => $verified ? 1 : 0,
        ]);
        $userId = (int) $this->db->lastInsertId();
        $this->userIds[] = $userId;
        return $userId;
    }

    public function test_send_verify_and_confirm_marks_email_verified(): void
    {
        $userId = $this->createUser('ok');
        $service = $this->makeService();

        self::assertTrue($service->sendForUser($userId));
        self::assertCount(1, $this->sentEmails);

        $matched = preg_match('/[?&]verify_token=([a-f0-9]{64})/', $this->sentEmails[0]['text'], $m);
        self::assertSame(1, $matched, 'Verification URL token missing from email body.');
        $rawToken = $m[1];

        // Only the hash is stored.
        $storedHash = (string) $this->db->fetchOne(
            'SELECT email_verification_token_hash FROM users WHERE user_id = ?',
            [$userId]
        );
        self::assertSame(hash('sha256', $rawToken), $storedHash);
        self::assertNotSame($rawToken, $storedHash);

        $service->verify($rawToken);

        $row = $this->db->fetchAssociative(
            'SELECT email_verified, email_verification_token_hash FROM users WHERE user_id = ?',
            [$userId]
        );
        self::assertSame(1, (int) $row['email_verified']);
        self::assertNull($row['email_verification_token_hash']);

        // Token cannot be reused.
        $this->expectException(InvalidArgumentException::class);
        $service->verify($rawToken);
    }

    public function test_invalid_and_expired_tokens_rejected(): void
    {
        $service = $this->makeService();

        try {
            $service->verify(str_repeat('a', 64));
            self::fail('Expected InvalidArgumentException for unknown token.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('invalid', strtolower($e->getMessage()));
        }

        try {
            $service->verify('not-a-token');
            self::fail('Expected InvalidArgumentException for malformed token.');
        } catch (InvalidArgumentException $e) {
            // expected
        }

        // Expired token.
        $userId = $this->createUser('exp');
        $rawToken = bin2hex(random_bytes(32));
        $this->db->executeStatement(
            'UPDATE users SET email_verification_token_hash = ?,
             email_verification_expires = DATE_SUB(NOW(), INTERVAL 1 HOUR)
             WHERE user_id = ?',
            [hash('sha256', $rawToken), $userId]
        );

        try {
            $service->verify($rawToken);
            self::fail('Expected InvalidArgumentException for expired token.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('expired', strtolower($e->getMessage()));
        }
    }

    public function test_resend_returns_generic_message_and_is_rate_limited(): void
    {
        $userId = $this->createUser('resend');
        $email = "ev_resend@example.test";
        // Point the user at the tracked email.
        $this->db->executeStatement('UPDATE users SET email = ? WHERE user_id = ?', [$email, $userId]);

        $service = $this->makeService();

        // Unknown email gets the same generic message (no enumeration).
        $msgUnknown = $service->requestResend('nobody_' . bin2hex(random_bytes(3)) . '@example.test', '198.51.100.10');
        self::assertSame(EmailVerificationService::GENERIC_RESEND_MESSAGE, $msgUnknown);

        $msgKnown = $service->requestResend($email, '198.51.100.10');
        self::assertSame(EmailVerificationService::GENERIC_RESEND_MESSAGE, $msgKnown);
        self::assertNotEmpty($this->sentEmails);

        // Per-email cap: MAX_SENDS_PER_EMAIL sends per hour, then generic silence.
        for ($i = 0; $i < EmailVerificationService::MAX_SENDS_PER_EMAIL; $i++) {
            $service->requestResend($email, '198.51.100.11');
        }
        $countBefore = count($this->sentEmails);
        $service->requestResend($email, '198.51.100.11');
        self::assertCount($countBefore, $this->sentEmails, 'Rate-limited resend must not send another email.');
    }

    public function test_already_verified_user_gets_no_email(): void
    {
        $userId = $this->createUser('ver', verified: true);
        $email = "ev_ver@example.test";
        $this->db->executeStatement('UPDATE users SET email = ? WHERE user_id = ?', [$email, $userId]);

        $service = $this->makeService();
        self::assertFalse($service->sendForUser($userId));
        self::assertCount(0, $this->sentEmails);
    }

    private function makeService(): EmailVerificationService
    {
        $emailsRef = &$this->sentEmails;
        $mailer = new class($emailsRef) implements MailTransportInterface {
            private $emails;

            public function __construct(&$emails)
            {
                $this->emails = &$emails;
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): bool
            {
                $this->emails[] = ['to' => $toEmail, 'text' => $textBody];
                return true;
            }
        };

        return new EmailVerificationService(
            $this->db,
            new UserRepository(),
            $mailer,
            new AuditLogService(),
            new RateLimiter($this->tempDir),
            'http://localhost/CraftFlow'
        );
    }
}
