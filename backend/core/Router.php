<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CraftFlow Router
 *
 * Provides simple HTTP method + URI routing for the application.
 * Routes are registered with add() and matched with dispatch().
 */
class Router
{
    /** @var array<array{method: string, uri: string, controller: string}> */
    protected array $routes = [];

    /**
     * Register a route.
     *
     * @param string $method   HTTP method (GET, POST, PUT, DELETE, etc.)
     * @param string $uri      Route URI pattern
     * @param string $controller Controller action string (e.g. 'Controllers\AppointmentController@create')
     */
    public function add(string $method, string $uri, string $controller): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'uri' => $uri,
            'controller' => $controller,
        ];
    }

    /**
     * Dispatch the current request to the matching route.
     *
     * @param string $method HTTP method
     * @param string $uri    Request URI
     * @return string|null Controller action string or null if no match
     */
    public function dispatch(string $method, string $uri): ?string
    {
        $method = strtoupper($method);

        // Normalize URI: remove query string
        $uri = parse_url($uri, PHP_URL_PATH) ?? $uri;
        $uri = rtrim($uri, '/');
        if ($uri === '') {
            $uri = '/';
        }

        foreach ($this->routes as $route) {
            if ($route['method'] === $method && $route['uri'] === $uri) {
                return $route['controller'];
            }
        }

        return null;
    }

    /** @return array<array{method: string, uri: string, controller: string}> */
    public function getRoutes(): array
    {
        return $this->routes;
    }
}
