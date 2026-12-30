<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CraftFlow Application Bootstrap
 *
 * Initializes the application: environment, database connection, exception handling,
 * and request dispatching.
 */
class Application
{
    private Router $router;
    private Request $request;
    private Response $response;
    private ExceptionHandler $exceptionHandler;
    private ?array $user = null;

    public function __construct(array $config)
    {
        // Initialize exception handler first
        $this->response = new Response();
        $this->exceptionHandler = new ExceptionHandler($this->response);
        $this->exceptionHandler->register();

        // Initialize router
        $this->router = new Router();

        // Initialize request
        $this->request = Request::createFromGlobals();

        // Attempt to load authenticated user from session
        $this->loadUser();
    }

    /**
     * Load authenticated user from session if available.
     *
     * The session snapshot is re-validated against the database on every
     * request so that accounts deactivated after login lose access
     * immediately instead of retaining a stale authenticated session.
     */
    private function loadUser(): void
    {
        if (!isset($_SESSION['user'])) {
            return;
        }

        $sessionUser = $_SESSION['user'];
        $userId = $sessionUser['user_id'] ?? null;

        if ($userId === null) {
            unset($_SESSION['user']);
            return;
        }

        try {
            $status = Database::getConnection()->fetchOne(
                'SELECT account_status FROM users WHERE user_id = ?',
                [(int) $userId]
            );
        } catch (\Throwable $e) {
            // Fail closed: if the status cannot be verified, do not trust the session.
            unset($_SESSION['user']);
            return;
        }

        if ($status !== 'ACTIVE') {
            unset($_SESSION['user']);
            return;
        }

        $sessionUser['account_status'] = 'ACTIVE';
        $_SESSION['user'] = $sessionUser;
        $this->user = $sessionUser;
    }

    /**
     * Set the authenticated user (used after login).
     */
    public function setUser(array $user): void
    {
        $this->user = $user;
        $_SESSION['user'] = $user;
    }

    /**
     * Clear the authenticated user (used after logout).
     */
    public function clearUser(): void
    {
        $this->user = null;
        unset($_SESSION['user']);
    }

    public function getRouter(): Router
    {
        return $this->router;
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    public function getResponse(): Response
    {
        return $this->response;
    }

    public function getUser(): ?array
    {
        return $this->user;
    }

    public function isAuthenticated(): bool
    {
        return $this->user !== null;
    }

    /**
     * Register routes and dispatch the request.
     */
    
public function run(): void
{
    $uri = $this->request->uri;
    $method = $this->request->method;

    try {
        $controllerAction = $this->router->dispatch($method, $uri);

        if ($controllerAction === null) {
            $this->response->error('Not found', Response::NOT_FOUND);
            return;
        }

        // Parse Controller@method
$controllerActionName = $controllerAction['controller'];
$routeParams = $controllerAction['params'];

$parts = explode('@', $controllerActionName, 2);
$controllerClass = $parts[0];
$methodName = $parts[1] ?? 'index';

        // Resolve controller namespace
        if (!str_starts_with($controllerClass, 'App\\')) {
            $controllerClass = 'App\\Controllers\\' . $controllerClass;
        }

        if (!class_exists($controllerClass)) {
            $this->response->error(
                'Controller not found',
                Response::INTERNAL_SERVER_ERROR
            );
            return;
        }

        // Create controller with required dependencies
        $controller = new $controllerClass(
            $this,
            $this->request,
            $this->response,
            $this->user
        );

        if (!method_exists($controller, $methodName)) {
            $this->response->error(
                'Action not found',
                Response::INTERNAL_SERVER_ERROR
            );
            return;
        }

        // Execute the requested controller action
       $controller->$methodName(...array_values($routeParams));

    } catch (\Throwable $e) {
        error_log('Controller error: ' . $e->getMessage());
        throw $e;
    }
}
}