<?php

declare(strict_types=1);

namespace App\Services;

use Doctrine\DBAL\Connection;

/**
 * Database-backed advisory lock for appointment slot resources.
 *
 * Replaces the file-based SlotLock (flock on storage/locks) which cannot work
 * across multiple backend instances or on Render's ephemeral filesystem.
 *
 * Uses:
 * - PostgreSQL: pg_advisory_lock() / pg_advisory_unlock() — session-level
 *   advisory locks, released explicitly or when the DB connection closes.
 * - MariaDB: GET_LOCK() / RELEASE_LOCK() — session-level named locks.
 *
 * Both mechanisms are distributed: they work across all backend instances
 * sharing the same database, which is required for Render multi-instance
 * deployments.
 */
class DatabaseSlotLock implements SlotLockInterface
{
    private Connection $db;
    private bool $isPostgreSQL;

    /** @var array<string, bool> */
    private array $held = [];

    public function __construct(Connection $db)
    {
        $this->db = $db;
        $platformClass = get_class($db->getDatabasePlatform());
        $this->isPostgreSQL = str_contains($platformClass, 'PostgreSQL');
    }

    /**
     * Acquire an exclusive lock for the given resource key.
     *
     * @param string $resource e.g. "appt-date:2027-03-15"
     * @throws \RuntimeException when the lock cannot be acquired
     */
    public function acquire(string $resource): void
    {
        if (isset($this->held[$resource])) {
            return; // already held by this instance
        }

        if ($this->isPostgreSQL) {
            // Derive a 32-bit integer key from the resource string.
            // CRC32 collisions only cause overly-conservative locking (safe).
            $key = (int) (string) hash('crc32', $resource);
            $this->db->executeStatement('SELECT pg_advisory_lock(?)', [$key]);
        } else {
            // MariaDB: GET_LOCK returns 1 on success, 0 on timeout, NULL on error.
            $result = $this->db->fetchOne('SELECT GET_LOCK(?, 5)', [$resource]);
            if ($result === '0' || $result === 0) {
                throw new SlotLockTimeoutException(
                    'This time slot is being booked by another request. Please try again.'
                );
            }
            if ($result !== '1' && $result !== 1) {
                throw new \RuntimeException('Slot lock could not be acquired.');
            }
        }

        $this->held[$resource] = true;
    }

    /**
     * Release a previously acquired lock. Safe to call for unknown resources.
     */
    public function release(string $resource): void
    {
        $held = $this->held[$resource] ?? false;
        if (!$held) {
            return;
        }
        unset($this->held[$resource]);

        if ($this->isPostgreSQL) {
            $key = (int) (string) hash('crc32', $resource);
            $this->db->executeStatement('SELECT pg_advisory_unlock(?)', [$key]);
        } else {
            $this->db->executeStatement('SELECT RELEASE_LOCK(?)', [$resource]);
        }
    }

    /**
     * Release every lock held by this instance (request shutdown safety).
     */
    public function releaseAll(): void
    {
        foreach (array_keys($this->held) as $resource) {
            $this->release($resource);
        }
    }
}
