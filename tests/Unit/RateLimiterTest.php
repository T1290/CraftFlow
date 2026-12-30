<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\RateLimiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private string $dir;
    private RateLimiter $limiter;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cf_ratelimit_test_' . uniqid();
        $this->limiter = new RateLimiter($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function testAllowsUpToMaxAttemptsThenBlocks(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($this->limiter->attempt('b', 'id', 3, 60));
        }
        $this->assertFalse($this->limiter->attempt('b', 'id', 3, 60));
    }

    public function testBucketsAreIndependent(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $this->limiter->attempt('b1', 'id', 2, 60);
        }
        $this->assertFalse($this->limiter->attempt('b1', 'id', 2, 60));
        $this->assertTrue($this->limiter->attempt('b2', 'id', 2, 60));
        $this->assertTrue($this->limiter->attempt('b1', 'other', 2, 60));
    }

    public function testWindowExpiryAllowsNewAttempts(): void
    {
        $this->limiter->attempt('b', 'id', 1, 60);
        $this->assertFalse($this->limiter->attempt('b', 'id', 1, 60));

        // Backdate the stored timestamps beyond the window.
        $file = $this->dir . '/' . hash('sha256', 'b:id') . '.json';
        $timestamps = json_decode((string) file_get_contents($file), true);
        file_put_contents($file, json_encode(array_map(fn($t) => $t - 120, $timestamps)));

        $this->assertTrue($this->limiter->attempt('b', 'id', 1, 60));
    }

    public function testClearResetsCounter(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $this->limiter->attempt('b', 'id', 2, 60);
        }
        $this->limiter->clear('b', 'id');
        $this->assertTrue($this->limiter->attempt('b', 'id', 2, 60));
    }
}
