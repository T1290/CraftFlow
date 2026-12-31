<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Common interface for appointment slot locking implementations
 * (file-based SlotLock and database-backed DatabaseSlotLock).
 */
interface SlotLockInterface
{
    public function acquire(string $resource): void;

    public function release(string $resource): void;

    public function releaseAll(): void;
}
