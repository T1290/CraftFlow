<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CraftFlow HTTP Response
 *
 * Provides helper methods for sending JSON responses with proper status codes.
 */
class Response
{
    public const OK = 200;
    public const CREATED = 201;
    public const BAD_REQUEST = 400;
    public const UNAUTHORIZED = 401;
    public const FORBIDDEN = 403;
    public const NOT_FOUND = 404;
    public const UNPROCESSABLE_ENTITY = 422;
    public const INTERNAL_SERVER_ERROR = 500;
    public const CONFLICT = 409;

    /**
     * Send a JSON response.
     *
     * @param mixed  $data    Response data
     * @param int    $status  HTTP status code
     * @param array  $headers Additional headers
     */
    public static function json(mixed $data, int $status = self::OK, array $headers = []): void
    {
        http_response_code($status);

        foreach ($headers as $name => $value) {
            header("$name: $value");
        }

        header('Content-Type: application/json; charset=utf-8');

        // Security headers for API responses. JSON is never rendered, so a
        // deny-all CSP plus nosniff/frame protections are safe and cheap.
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');

        // HSTS only when actually served over HTTPS (directly or via proxy).
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        if ($isHttps) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }

        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Send a success response.
     */
    public static function success(mixed $data = null, string $message = '', int $status = self::OK): void
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * Send an error response.
     *
     * @param mixed $errors Validation errors or error details
     */
    public static function error(string $message, int $status = self::BAD_REQUEST, mixed $errors = null): void
    {
        self::json([
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ], $status);
    }
}
