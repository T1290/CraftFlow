<?php
declare(strict_types=1);

namespace App\Core;

/**
 * CraftFlow Router
 *
 * Supports static and dynamic HTTP routes.
 * Example: /api/appointments/{id}
 */
class Router
{
    protected array $routes = [];

    /**
     * Register a route.
     */
    public function add(
        string $method,
        string $uri,
        string $controller
    ): void {
        $this->routes[] = [
            'method' => strtoupper($method),
            'uri' => $uri,
            'controller' => $controller,
        ];
    }

    /**
     * Match a request against registered routes.
     *
     * @return array{controller: string, params: array}|null
     */
    public function dispatch(string $method, string $uri): ?array
    {
        $method = strtoupper($method);

        $uri = parse_url($uri, PHP_URL_PATH) ?? $uri;
        $uri = rtrim($uri, '/');

        if ($uri === '') {
            $uri = '/';
        }

        $routes = $this->routes;

// Match routes with fewer dynamic parameters first.
// Static routes must take priority over dynamic routes.
usort($routes, function ($a, $b) {
    return substr_count($a['uri'], '{')
        <=> substr_count($b['uri'], '{');
});

foreach ($routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            $paramNames = [];

            // Convert {parameter} placeholders into regex groups.
            $pattern = preg_replace_callback(
                '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
                function ($matches) use (&$paramNames) {
                    $paramNames[] = $matches[1];
                    return '([^/]+)';
                },
                $route['uri']
            );

            $pattern = '#^' . $pattern . '/?$#';

            if (preg_match($pattern, $uri, $matches)) {
                array_shift($matches);

                $params = [];

                foreach ($paramNames as $index => $name) {
                    $params[$name] = rawurldecode($matches[$index]);
                }

                return [
                    'controller' => $route['controller'],
                    'params' => $params,
                ];
            }
        }

        return null;
    }

    /**
     * Return registered routes.
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }
}
