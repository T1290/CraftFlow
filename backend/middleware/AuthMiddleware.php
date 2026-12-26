<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Application;
use App\Core\Response;

/**
 * Authentication Middleware
 *
 * Ensures the user is authenticated before accessing protected routes.
 */
class AuthMiddleware
{
    public function __invoke(Application $app): void
    {
        if (!$app->isAuthenticated()) {
            $app->getResponse()->error('Authentication required', Response::UNAUTHORIZED);
            exit;
        }
    }
}

/**
 * Role Middleware
 *
 * Ensures the authenticated user has one of the required roles.
 */
class RoleMiddleware
{
    /** @var string[] */
    private array $allowedRoles;

    public function __construct(string ...$roles)
    {
        $this->allowedRoles = $roles;
    }

    public function __invoke(Application $app): void
    {
        if (!$app->isAuthenticated()) {
            $app->getResponse()->error('Authentication required', Response::UNAUTHORIZED);
            exit;
        }

        $userRole = $app->getUser()['role'] ?? null;
        if (!in_array($userRole, $this->allowedRoles, true)) {
            $app->getResponse()->error('Insufficient permissions', Response::FORBIDDEN);
            exit;
        }
    }
}

/**
 * Customer Ownership Middleware
 *
 * Ensures the customer can only access their own resources.
 * Checks that a customer_id parameter matches the authenticated user's ID.
 */
class CustomerOwnershipMiddleware
{
    public function __invoke(Application $app): void
    {
        $user = $app->getUser();
        if (!$user) {
            $app->getResponse()->error('Authentication required', Response::UNAUTHORIZED);
            exit;
        }

        if ($user['role'] !== 'CUSTOMER') {
            return; // Non-customers bypass this check
        }

        $request = $app->getRequest();
        $customerId = $request->getInput('customer_id');
        $appointmentId = $request->getInput('appointment_id');
        $idFromUri = $request->getAttribute('id');

        // If the request specifies a customer_id, it must match the authenticated user
        if ($customerId !== null && (int) $customerId !== (int) $user['user_id']) {
            $app->getResponse()->error('Access denied: cannot access another customer\'s resources', Response::FORBIDDEN);
            exit;
        }
    }
}
