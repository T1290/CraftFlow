<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CraftFlow Base Controller
 *
 * All application controllers should extend this class.
 * Provides access to the authenticated user and helper methods.
 */
abstract class Controller
{
    /** @var array|null Authenticated user data from the session/token */
    protected ?array $user = null;

    /** @var Request Current HTTP request */
    protected Request $request;

    /** @var Response Current HTTP response */
    protected Response $response;

    public function __construct(Request $request, Response $response, ?array $user = null)
    {
        $this->request = $request;
        $this->response = $response;
        $this->user = $user;
    }

    /**
     * Get the authenticated user.
     */
    public function getUser(): ?array
    {
        return $this->user;
    }

    /**
     * Check if user is authenticated.
     */
    public function isAuthenticated(): bool
    {
        return $this->user !== null;
    }

    /**
     * Get the authenticated user's ID.
     */
    public function getUserId(): ?int
    {
        return $this->user['user_id'] ?? null;
    }

    /**
     * Get the authenticated user's role.
     */
    public function getUserRole(): ?string
    {
        return $this->user['role'] ?? null;
    }

    /**
     * Check if user has one of the given roles.
     */
    public function hasRole(array $roles): bool
    {
        if (!$this->user) {
            return false;
        }
        return in_array($this->user['role'] ?? '', $roles, true);
    }

    /**
     * Get input value from request.
     */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->request->getInput($key, $default);
    }
}
