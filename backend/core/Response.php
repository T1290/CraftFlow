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
