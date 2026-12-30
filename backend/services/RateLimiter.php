<?php

declare(strict_types=1);

namespace App\Services;

/**
 * File-based sliding-window rate limiter.
 *
 * Uses SHA-256 hashed keys so raw emails or IP addresses are never stored
 * in filenames or logs. No database schema changes required.
 */
class RateLimiter implements RateLimiterInterface
{
    private string $storageDir;

    public function __construct(?string $storageDir = null)
    {
        $this->storageDir = $storageDir ?? (dirname(__DIR__, 2) . '/storage/cache/rate_limits');
    }

    /**
     * Check whether the key is allowed under the limit and record the hit.
     * Returns true if allowed, false if rate-limited.
     */
    public function attempt(string $bucket, string $identifier, int $maxAttempts, int $windowSeconds): bool
    {
        if (!is_dir($this->storageDir) && !@mkdir($this->storageDir, 0770, true) && !is_dir($this->storageDir)) {
            error_log('CraftFlow rate limiter directory could not be created.');
            return true;
        }

        $keyHash = hash('sha256', $bucket . ':' . $identifier);
        $filePath = $this->storageDir . '/' . $keyHash . '.json';

        $handle = @fopen($filePath, 'c+');
        if ($handle === false) {
            error_log('CraftFlow rate limiter file could not be opened.');
            return true;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return true;
            }

            $raw = stream_get_contents($handle);
            $timestamps = [];
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $timestamps = $decoded;
                }
            }

            $now = time();
            $cutoff = $now - $windowSeconds;
            $timestamps = array_values(array_filter(
                $timestamps,
                static fn($ts): bool => is_int($ts) && $ts > $cutoff
            ));

            if (count($timestamps) >= $maxAttempts) {
                $this->writeLocked($handle, $timestamps);
                return false;
            }

            $timestamps[] = $now;
            $this->writeLocked($handle, $timestamps);
            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Clear a specific bucket/identifier entry (useful in tests).
     */
    public function clear(string $bucket, string $identifier): void
    {
        $keyHash = hash('sha256', $bucket . ':' . $identifier);
        $filePath = $this->storageDir . '/' . $keyHash . '.json';
        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }

    /**
     * @param resource $handle
     * @param int[] $timestamps
     */
    private function writeLocked($handle, array $timestamps): void
    {
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($timestamps));
        fflush($handle);
    }
}
