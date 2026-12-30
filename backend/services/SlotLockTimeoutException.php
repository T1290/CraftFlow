<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Thrown when a slot lock cannot be acquired within the timeout.
 * Controllers should map this to HTTP 409 (conflict / retry).
 */
class SlotLockTimeoutException extends \RuntimeException
{
}
