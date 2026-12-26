<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CraftFlow Exception Handler
 *
 * Centralized exception and error handling for the application.
 * Converts PHP errors and exceptions into JSON API responses.
 */
class ExceptionHandler
{
    /** @var Response */
    private Response $response;

    public function __construct(Response $response)
    {
        $this->response = $response;
    }

    /**
     * Register the exception and error handlers.
     */
    public function register(): void
    {
        set_exception_handler([$this, 'handleException']);
        set_error_handler([$this, 'handleError']);
    }

    /**
     * Handle uncaught exceptions.
     */
    public function handleException(\Throwable $exception): void
    {
        $status = Response::INTERNAL_SERVER_ERROR;
        $message = 'Internal server error';
        $errors = null;

        // Map known exception types to status codes
        if ($exception instanceof \InvalidArgumentException) {
            $status = Response::BAD_REQUEST;
            $message = $exception->getMessage();
        } elseif ($exception instanceof \LogicException) {
            $status = Response::BAD_REQUEST;
            $message = $exception->getMessage();
        } elseif ($exception instanceof \Doctrine\DBAL\Exception) {
            $status = Response::BAD_REQUEST;
            $message = 'Database operation failed';
        }

        // In debug mode, include exception details
        $errors = null;
        if (isset($_ENV['APP_DEBUG']) && filter_var($_ENV['APP_DEBUG'], FILTER_VALIDATE_BOOLEAN)) {
            $errors = [
                'class' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
            ];
        }

        error_log('Exception: ' . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine());

        $this->response->error($message, $status, $errors);
    }

    /**
     * Handle PHP errors (converted to exceptions).
     */
    public function handleError(int $errno, string $errstr, string $errfile, int $errline): bool
    {
        throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
        return true;
    }
}
