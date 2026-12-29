<?php

declare(strict_types=1);

namespace Tests\Integration\Services;

use App\Core\Database;
use App\Repositories\PasswordResetTokenRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLogService;
use App\Services\MailTransportInterface;
use App\Services\PasswordResetService;
use App\Services\RateLimiter;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests for PasswordResetService against craftflow_test.
 *
 * Uses a mock mail transport — never sends real emails.
 * Strictly guarded by tests/bootstrap.php (DATABASE() === 'craftflow_test').
 */
final class PasswordResetIntegrationTest extends TestCase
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

        $this->tempDir = sys_get_temp_dir() . '/craftflow_pr_int_' . bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0770, true);
        $this->sentEmails = [];
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->userIds as $userId) {
                $this->db->executeStatement('DELETE FROM audit_logs WHERE user_id = ?', [$userId]);
                $this->db->executeStatement('DELETE FROM password_reset_tokens WHERE user_id = ?', [$userId]);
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

    public function test_end_to_end_password_reset_persists_hash_and_audit_log(): void
    {
        $suffix = bin2hex(random_bytes(5));
        $email = "pr_{$suffix}@example.test";
        $this->db->insert('users', [
            'full_name' => 'PR Integration User',
            'username' => "pr_user_{$suffix}",
            'email' => $email,
            'password_hash' => password_hash('InitialPass123!', PASSWORD_DEFAULT),
            'role' => 'CUSTOMER',
            'account_status' => 'ACTIVE',
            'email_verified' => 1,
        ]);
        $userId = (int) $this->db->lastInsertId();
        $this->userIds[] = $userId;

        $service = $this->makeService();
        $msg = $service->requestReset($email, '127.0.0.1');

        self::assertSame(PasswordResetService::GENERIC_REQUEST_MESSAGE, $msg);
        self::assertCount(1, $this->sentEmails);

        $matched = preg_match('/reset_token=([a-f0-9]{64})/', $this->sentEmails[0]['text'], $m);
        self::assertSame(1, $matched);
        $rawToken = $m[1];

        $storedHash = $this->db->fetchOne(
            'SELECT token_hash FROM password_reset_tokens WHERE user_id = ?',
            [$userId]
        );
        self::assertSame(hash('sha256', $rawToken), $storedHash);
        self::assertNotSame($rawToken, $storedHash);

        self::assertTrue($service->validateToken($rawToken));

        $service->resetPassword($rawToken, 'UpdatedPass456!', 'UpdatedPass456!');

        $newHash = (string) $this->db->fetchOne(
            'SELECT password_hash FROM users WHERE user_id = ?',
            [$userId]
        );
        self::assertFalse(password_verify('InitialPass123!', $newHash));
        self::assertTrue(password_verify('UpdatedPass456!', $newHash));

        $actions = $this->db->fetchFirstColumn(
            'SELECT action FROM audit_logs WHERE user_id = ? ORDER BY id ASC',
            [$userId]
        );
        self::assertSame(['PASSWORD_RESET_REQUEST', 'PASSWORD_RESET_COMPLETE'], $actions);

        $this->expectException(InvalidArgumentException::class);
        $service->resetPassword($rawToken, 'ReusePass789!', 'ReusePass789!');
    }

    public function test_unverified_user_cannot_receive_reset_link(): void
    {
        $suffix = bin2hex(random_bytes(5));
        $email = "pr_unver_{$suffix}@example.test";
        $this->db->insert('users', [
            'full_name' => 'PR Unverified User',
            'username' => "pr_unver_{$suffix}",
            'email' => $email,
            'password_hash' => password_hash('InitialPass123!', PASSWORD_DEFAULT),
            'role' => 'CUSTOMER',
            'account_status' => 'ACTIVE',
            'email_verified' => 0,
        ]);
        $userId = (int) $this->db->lastInsertId();
        $this->userIds[] = $userId;

        $service = $this->makeService();
        $msg = $service->requestReset($email, '127.0.0.1');

        self::assertSame(PasswordResetService::GENERIC_REQUEST_MESSAGE, $msg);
        self::assertCount(0, $this->sentEmails);
        self::assertSame(
            0,
            (int) $this->db->fetchOne('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = ?', [$userId])
        );
    }

    private function makeService(): PasswordResetService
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

        return new PasswordResetService(
            $this->db,
            new UserRepository(),
            new PasswordResetTokenRepository($this->db),
            $mailer,
            new AuditLogService(),
            new RateLimiter($this->tempDir),
            'http://localhost/CraftFlow'
        );
    }
}
