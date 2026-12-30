<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use Doctrine\DBAL\Connection;

/**
 * Repository for the existing password_reset_tokens table.
 *
 * Stores and queries SHA-256 token hashes only — never raw reset tokens.
 */
class PasswordResetTokenRepository
{
    private Connection $db;

    public function __construct(?Connection $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Insert a new hashed reset token expiring in $ttlMinutes from DB NOW().
     */
    public function create(int $userId, string $tokenHash, int $ttlMinutes = 15): int
    {
        $ttl = max(1, (int) $ttlMinutes);
        $isPg = str_contains(get_class($this->db->getDatabasePlatform()), 'PostgreSQL');
        $expr = $isPg
            ? "NOW() + ({$ttl} * INTERVAL '1 minute')"
            : "DATE_ADD(NOW(), INTERVAL {$ttl} MINUTE)";

        $this->db->executeStatement(
            "INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
             VALUES (?, ?, {$expr})",
            [$userId, $tokenHash]
        );

        return (int) $this->db->lastInsertId('password_reset_tokens_token_id_seq');
    }

    /**
     * Invalidate all unused reset tokens for a given user.
     */
    public function invalidateUnusedForUser(int $userId): int
    {
        return $this->db->executeStatement(
            'UPDATE password_reset_tokens
             SET used_at = NOW()
             WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        );
    }

    /**
     * Find a reset token record by its SHA-256 hash along with account eligibility.
     * Never selects password_hash.
     */
    public function findByTokenHash(string $tokenHash): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT
                prt.token_id,
                prt.user_id,
                prt.expires_at,
                prt.used_at,
                (prt.expires_at <= NOW()) AS is_expired,
                u.account_status,
                u.email_verified
             FROM password_reset_tokens prt
             INNER JOIN users u ON u.user_id = prt.user_id
             WHERE prt.token_hash = ?
             LIMIT 1',
            [$tokenHash]
        );

        return $row ?: null;
    }

    /**
     * Lock a reset token row for update inside a database transaction.
     * Never selects password_hash.
     */
    public function findByTokenHashForUpdate(string $tokenHash): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT
                prt.token_id,
                prt.user_id,
                prt.expires_at,
                prt.used_at,
                (prt.expires_at <= NOW()) AS is_expired,
                u.account_status,
                u.email_verified
             FROM password_reset_tokens prt
             INNER JOIN users u ON u.user_id = prt.user_id
             WHERE prt.token_hash = ?
             LIMIT 1
             FOR UPDATE',
            [$tokenHash]
        );

        return $row ?: null;
    }

    /**
     * Mark a specific token as consumed.
     */
    public function markUsed(int $tokenId): bool
    {
        return $this->db->executeStatement(
            'UPDATE password_reset_tokens
             SET used_at = NOW()
             WHERE token_id = ? AND used_at IS NULL',
            [$tokenId]
        ) > 0;
    }

    /**
     * Count reset tokens created for a user within the last $windowMinutes minutes.
     */
    public function countRecentForUser(int $userId, int $windowMinutes = 15): int
    {
        $window = max(1, (int) $windowMinutes);
        $isPg = str_contains(get_class($this->db->getDatabasePlatform()), 'PostgreSQL');
        $expr = $isPg
            ? "NOW() - ({$window} * INTERVAL '1 minute')"
            : "DATE_SUB(NOW(), INTERVAL {$window} MINUTE)";

        return (int) $this->db->fetchOne(
            "SELECT COUNT(*)
             FROM password_reset_tokens
             WHERE user_id = ?
               AND created_at >= {$expr}",
            [$userId]
        );
    }
}
