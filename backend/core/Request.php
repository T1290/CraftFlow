<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CraftFlow HTTP Request
 *
 * Encapsulates PHP superglobals into a simple request object.
 */
class Request
{
    public string $method;
    public string $uri;
    public array $query;
    public array $body;
    public array $headers;
    public array $files;
    public array $cookies;
    public array $session;
    public array $attributes;

    public function __construct(
        string $method,
        string $uri,
        array $query,
        array $body,
        array $headers,
        array $files,
        array $cookies,
        array $session,
        array $attributes = []
    ) {
        $this->method = $method;
        $this->uri = $uri;
        $this->query = $query;
        $this->body = $body;
        $this->headers = $headers;
        $this->files = $files;
        $this->cookies = $cookies;
        $this->session = $session;
        $this->attributes = $attributes;
    }

    public static function createFromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

// Extract the URL path
$uri = parse_url($uri, PHP_URL_PATH) ?? '/';

// Remove the front-controller path (index.php)
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';

if ($scriptName !== '' && str_starts_with($uri, $scriptName)) {
    $uri = substr($uri, strlen($scriptName));
}

// Ensure the route starts with /
$uri = '/' . ltrim($uri, '/');
        $query = $_GET ?? [];
        $files = $_FILES ?? [];
        $cookies = $_COOKIE ?? [];
        $session = $_SESSION ?? [];
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headerName = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$headerName] = $value;
            }
        }

        // Handle CONTENT_TYPE and CONTENT_LENGTH
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['Content-Type'] = $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['Content-Length'] = $_SERVER['CONTENT_LENGTH'];
        }

        // Parse body based on content type
        $body = [];
        $contentType = $headers['Content-Type'] ?? '';

        if (str_contains($contentType, 'application/json')) {
            $rawBody = file_get_contents('php://input');
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        } elseif (str_contains($contentType, 'application/x-www-form-urlencoded')) {
            $body = $_POST ?? [];
        }

        return new self($method, $uri, $query, $body, $headers, $files, $cookies, $session);
    }

    public function getInput(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function hasInput(string $key): bool
    {
        return isset($this->body[$key]) || isset($this->query[$key]);
    }

    public function getAttribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }
}
