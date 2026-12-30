<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Advisory file lock for appointment slot resources.
 *
 * Appointment conflict rules are date-scoped: an unassigned booking checks
 * for conflicts against EVERY appointment on that date (workshop-wide),
 * while a worker booking checks only that worker's appointments. Because the
 * workshop-wide check spans all workers, the smallest correct lock
 * granularity is one lock per appointment date — every write that can create
 * or move a blocking appointment on a date serializes on that date's lock.
 * Different dates remain fully parallel; the rest of the system is untouched.
 *
 * Uses the same filesystem approach as RateLimiter (storage/locks), so it
 * works on this Apache/mod_php deployment where all requests share one host.
 * Locks are per-process file handles; they are always released in finally
 * blocks, including on exceptions and timeouts.
 */
class SlotLock implements SlotLockInterface
{
    private string $storageDir;
    private int $timeoutMs;
    private int $retryDelayMs;

    /** @var array<string, resource> */
    private array $held = [];

    public function __construct(?string $storageDir = null, int $timeoutMs = 5000, int $retryDelayMs = 50)
    {
        $this->storageDir = $storageDir ?? (dirname(__DIR__, 2) . '/storage/locks');
        $this->timeoutMs = $timeoutMs;
        $this->retryDelayMs = $retryDelayMs;
    }

    /**
     * Acquire an exclusive lock for the given resource key.
     *
     * @param string $resource e.g. "appt-date:2027-03-15"
     * @throws SlotLockTimeoutException when the lock stays busy past the timeout
     * @throws \RuntimeException when the lock directory/file cannot be used
     */
    public function acquire(string $resource): void
    {
        if (isset($this->held[$resource])) {
            return; // already held by this process
        }

        if (!is_dir($this->storageDir) && !@mkdir($this->storageDir, 0770, true) && !is_dir($this->storageDir)) {
            throw new \RuntimeException('Slot lock directory is unavailable');
        }

        $path = $this->storageDir . '/' . hash('sha256', $resource) . '.lock';
        $handle = @fopen($path, 'c');
        if ($handle === false) {
            throw new \RuntimeException('Slot lock file could not be opened');
        }

        $deadline = microtime(true) + ($this->timeoutMs / 1000);
        $locked = false;
        while (microtime(true) < $deadline) {
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                $locked = true;
                break;
            }
            usleep($this->retryDelayMs * 1000);
        }

        if (!$locked) {
            fclose($handle);
            throw new SlotLockTimeoutException(
                'This time slot is being booked by another request. Please try again.'
            );
        }

        $this->held[$resource] = $handle;
    }

    /**
     * Release a previously acquired lock. Safe to call for unknown resources.
     */
    public function release(string $resource): void
    {
        $handle = $this->held[$resource] ?? null;
        if ($handle === null) {
            return;
        }
        unset($this->held[$resource]);
        flock($handle, LOCK_UN);
        fclose($handle);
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
