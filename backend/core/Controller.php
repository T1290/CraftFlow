<?php

declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected Application $app;
    protected ?array $user = null;
    protected Request $request;
    protected Response $response;

    public function __construct(
        Application $app,
        Request $request,
        Response $response,
        ?array $user = null
    ) {
        $this->app = $app;
        $this->request = $request;
        $this->response = $response;
        $this->user = $user;
    }

    public function getUser(): ?array
    {
        return $this->user;
    }

    public function isAuthenticated(): bool
    {
        return $this->user !== null;
    }

    public function getUserId(): ?int
    {
        return $this->user['user_id'] ?? null;
    }

    public function getUserRole(): ?string
    {
        return $this->user['role'] ?? null;
    }

    public function hasRole(array $roles): bool
    {
        if (!$this->user) {
            return false;
        }

        return in_array($this->user['role'] ?? '', $roles, true);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->request->getInput($key, $default);
    }
}
