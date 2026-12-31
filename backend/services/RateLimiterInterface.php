<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Common interface for rate limiting implementations
 * (file-based RateLimiter and database-backed DatabaseRateLimiter).
 */
interface RateLimiterInterface
{
    /**
     * Check whether the key is allowed under the limit and record the hit.
     *
     * @param string $bucket        Rate limit bucket (e.g. 'password_reset_ip')
     * @param string $identifier    Hashed or opaque identifier to track
     * @param int $maxAttempts      Maximum attempts allowed within the window
     * @param int $windowSeconds    Sliding window length in seconds
     * @return bool True if allowed, false if rate-limited
     */
    public function attempt(string $bucket, string $identifier, int $maxAttempts, int $windowSeconds): bool;

    /**
     * Clear a specific bucket/identifier entry (useful in tests).
     */
    public function clear(string $bucket, string $identifier): void;
}
