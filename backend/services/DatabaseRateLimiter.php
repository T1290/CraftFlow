<?php

declare(strict_types=1);

namespace App\Services;

use Doctrine\DBAL\Connection;

/**
 * Database-backed sliding-window rate limiter.
 *
 * Replaces the file-based RateLimiter (flock + JSON files in
 * storage/cache/rate_limits) which cannot work across multiple backend
 * instances or on Render's ephemeral filesystem.
 *
 * Uses a database table for distributed rate limiting that works across all
 * backend instances sharing the same database. The same table DDL works on
 * both MariaDB (local development) and PostgreSQL (Neon production).
 */
class DatabaseRateLimiter implements RateLimiterInterface
{
    private Connection $db;
    private bool $isPostgreSQL;
    private bool $tableEnsured = false;

    public function __construct(Connection $db)
    {
        $this->db = $db;
        $platformClass = get_class($db->getDatabasePlatform());
        $this->isPostgreSQL = str_contains($platformClass, 'PostgreSQL');
    }

    /**
     * Check whether the key is allowed under the limit and record the hit.
     * Returns true if allowed, false if rate-limited.
     *
     * Fails open (returns true) if the database is unavailable.
     */
    public function attempt(string $bucket, string $identifier, int $maxAttempts, int $windowSeconds): bool
    {
        try {
            $this->ensureTable();

            $keyHash = hash('sha256', $bucket . ':' . $identifier);
            $now = (int) time();
            $cutoff = $now - $windowSeconds;

            return $this->db->transactional(function () use ($bucket, $keyHash, $maxAttempts, $cutoff, $now): bool {
                // Remove expired entries for this bucket/identifier.
                $this->db->executeStatement(
                    'DELETE FROM rate_limit_entries
                     WHERE bucket = ? AND identifier_hash = ? AND timestamp < ?',
                    [$bucket, $keyHash, $cutoff]
                );

                // Count remaining entries in the window.
                $count = (int) $this->db->fetchOne(
                    'SELECT COUNT(*) FROM rate_limit_entries
                     WHERE bucket = ? AND identifier_hash = ? AND timestamp >= ?',
                    [$bucket, $keyHash, $cutoff]
                );

                if ($count >= $maxAttempts) {
                    return false; // rate-limited
                }

                // Record this attempt.
                $this->db->executeStatement(
                    'INSERT INTO rate_limit_entries (bucket, identifier_hash, timestamp)
                     VALUES (?, ?, ?)',
                    [$bucket, $keyHash, $now]
                );

                return true;
            });
        } catch (\Throwable $e) {
            error_log('CraftFlow database rate limiter error: ' . $e->getMessage());
            return true; // fail open
        }
    }

    /**
     * Clear a specific bucket/identifier entry (used in tests).
     */
    public function clear(string $bucket, string $identifier): void
    {
        try {
            $this->ensureTable();
            $keyHash = hash('sha256', $bucket . ':' . $identifier);
            $this->db->executeStatement(
                'DELETE FROM rate_limit_entries
                 WHERE bucket = ? AND identifier_hash = ?',
                [$bucket, $keyHash]
            );
        } catch (\Throwable $e) {
            error_log('CraftFlow rate limiter clear error: ' . $e->getMessage());
        }
    }

    /**
     * Create the rate_limit_entries table if it does not yet exist.
     * Uses driver-appropriate DDL (SERIAL for PostgreSQL, AUTO_INCREMENT for MariaDB).
     */
    private function ensureTable(): void
    {
        if ($this->tableEnsured) {
            return;
        }

        if ($this->isPostgreSQL) {
            $this->db->executeStatement(
                'CREATE TABLE IF NOT EXISTS rate_limit_entries (
                    id SERIAL PRIMARY KEY,
                    bucket VARCHAR(100) NOT NULL,
                    identifier_hash VARCHAR(64) NOT NULL,
                    timestamp INT NOT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                )'
            );
            $this->db->executeStatement(
                'CREATE INDEX IF NOT EXISTS idx_rate_limit_entries_lookup
                 ON rate_limit_entries (bucket, identifier_hash, timestamp)'
            );
        } else {
            $this->db->executeStatement(
                'CREATE TABLE IF NOT EXISTS rate_limit_entries (
                    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    bucket VARCHAR(100) NOT NULL,
                    identifier_hash VARCHAR(64) NOT NULL,
                    timestamp INT NOT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                )'
            );
            $this->db->executeStatement(
                'CREATE INDEX IF NOT EXISTS idx_rate_limit_entries_lookup
                 ON rate_limit_entries (bucket, identifier_hash, timestamp)'
            );
        }

        $this->tableEnsured = true;
    }
}
