<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Entities\User;
use App\Repositories\UserRepository;
use Doctrine\DBAL\Connection;

/**
 * User Service
 *
 * Business logic for user/worker/customer account management.
 */
class UserService
{
    private UserRepository $repo;
    private Connection $db;

    public function __construct()
    {
        $this->repo = new UserRepository();
        $this->db = Database::getConnection();
    }

    public function create(array $data): User
    {
        $this->db->beginTransaction();

        try {
            // Validate role is allowed
            $role = $data['role'] ?? 'CUSTOMER';
            if (!in_array($role, ['CUSTOMER', 'WORKER', 'MANAGER'], true)) {
                throw new \InvalidArgumentException('Invalid role');
            }

            // Check duplicate username
            if ($this->repo->existsByUsername($data['username'])) {
                throw new \InvalidArgumentException('Username already exists');
            }

            // Check duplicate email
            if ($data['email'] && $this->repo->existsByEmail($data['email'])) {
                throw new \InvalidArgumentException('Email already exists');
            }

            $user = new User(
                fullName: $data['full_name'],
                username: $data['username'],
                role: $role,
                passwordHash: password_hash($data['password'], PASSWORD_DEFAULT),
                email: $data['email'] ?? null,
                phoneNumber: $data['phone_number'] ?? null,
                accountStatus: $data['account_status'] ?? 'ACTIVE'
            );

            $userId = $this->repo->create($user);
            $user->userId = $userId;

            $this->db->commit();

            return $user;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function getById(int $id): ?User
    {
        return $this->repo->findById($id);
    }

    public function getAll(?string $role = null, ?string $status = null): array
    {
        return $this->repo->findAll($role, $status);
    }

    public function update(int $id, array $data): ?User
    {
        $user = $this->repo->findById($id);
        if (!$user) {
            return null;
        }

        $this->db->beginTransaction();

        try {
            if (array_key_exists('full_name', $data)) {
                $user->fullName = $data['full_name'];
            }
            if (array_key_exists('username', $data)) {
                if ($this->repo->existsByUsername($data['username'], $id)) {
                    throw new \InvalidArgumentException('Username already exists');
                }
                $user->username = $data['username'];
            }
            if (array_key_exists('email', $data)) {
                if ($data['email'] && $this->repo->existsByEmail($data['email'], $id)) {
                    throw new \InvalidArgumentException('Email already exists');
                }
                $user->email = $data['email'];
            }
            if (array_key_exists('phone_number', $data)) {
                $user->phoneNumber = $data['phone_number'];
            }
            if (array_key_exists('role', $data)) {
                $user->role = $data['role'];
            }
            if (array_key_exists('account_status', $data)) {
                $user->accountStatus = $data['account_status'];
            }

            $this->repo->update($user);
            $this->db->commit();

            return $this->repo->findById($id);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function updateStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
            throw new \InvalidArgumentException('Invalid account status');
        }

        $user = $this->repo->findById($id);
        if (!$user) {
            return false;
        }

        $user->accountStatus = $status;
        return $this->repo->update($user);
    }

    public function delete(int $id): bool
    {
        // Check for dependent records before deleting
        $appointmentCount = $this->db->fetchOne(
            "SELECT COUNT(*) FROM appointments WHERE customer_id = ? OR assigned_user_id = ?",
            [$id, $id]
        );
        if ((int) $appointmentCount > 0) {
            throw new \InvalidArgumentException('Cannot delete user with existing appointments');
        }

        $orderCount = $this->db->fetchOne(
            "SELECT COUNT(*) FROM orders WHERE customer_id = ? OR created_by = ?",
            [$id, $id]
        );
        if ((int) $orderCount > 0) {
            throw new \InvalidArgumentException('Cannot delete user with existing orders');
        }

        return $this->repo->delete($id);
    }

    public function verifyPassword(string $username, string $password): ?User
    {
        $user = $this->repo->findByUsername($username);
        if (!$user) {
            return null;
        }

        if (!password_verify($password, $user->passwordHash)) {
            return null;
        }

        if ($user->accountStatus !== 'ACTIVE') {
            return null;
        }

        return $user;
    }
}
