<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Entities\User;
use Doctrine\DBAL\Connection;

class UserRepository
{
    private Connection $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function create(User $user): int
    {
        $this->db->executeStatement(
            "INSERT INTO users (full_name, username, email, phone_number, password_hash, role, account_status)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $user->fullName,
                $user->username,
                $user->email,
                $user->phoneNumber,
                $user->passwordHash,
                $user->role,
                $user->accountStatus,
            ]
        );

        return (int) $this->db->lastInsertId('users');
    }

    public function findById(int $id): ?User
    {
        $row = $this->db->fetchAssociative("SELECT * FROM users WHERE user_id = ?", [$id]);
        if (!$row) {
            return null;
        }
        return User::fromArray($row);
    }

    public function findByUsername(string $username): ?User
    {
        $row = $this->db->fetchAssociative("SELECT * FROM users WHERE username = ?", [$username]);
        if (!$row) {
            return null;
        }
        return User::fromArray($row);
    }

    public function findByEmail(string $email): ?User
    {
        $row = $this->db->fetchAssociative("SELECT * FROM users WHERE email = ?", [$email]);
        if (!$row) {
            return null;
        }
        return User::fromArray($row);
    }

    /**
     * Return email-verification eligibility fields for a user by email without exposing password_hash.
     *
     * @return array{user_id: int, full_name: string, email: string, account_status: string, email_verified: int}|null
     */
    public function findEligibilityByEmail(string $email): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT user_id, full_name, email, account_status, email_verified
             FROM users
             WHERE email = ?
             LIMIT 1',
            [$email]
        );

        if (!$row) {
            return null;
        }

        return [
            'user_id' => (int) $row['user_id'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'account_status' => (string) $row['account_status'],
            'email_verified' => (int) $row['email_verified'],
        ];
    }

    public function findAll(?string $role = null, ?string $status = null): array
    {
        $sql = "SELECT * FROM users WHERE 1=1";
        $params = [];

        if ($role !== null) {
            $sql .= " AND role = ?";
            $params[] = $role;
        }
        if ($status !== null) {
            $sql .= " AND account_status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY username ASC";

        $rows = $this->db->fetchAllAssociative($sql, $params);
        return array_map(fn(array $row): User => User::fromArray($row), $rows);
    }

    public function update(User $user): bool
    {
        $result = $this->db->executeStatement(
            "UPDATE users SET
                full_name = ?, username = ?, email = ?, phone_number = ?,
                role = ?, account_status = ?
             WHERE user_id = ?",
            [
                $user->fullName,
                $user->username,
                $user->email,
                $user->phoneNumber,
                $user->role,
                $user->accountStatus,
                $user->userId,
            ]
        );

        return $result > 0;
    }

    public function updatePassword(int $userId, string $passwordHash): bool
    {
        $result = $this->db->executeStatement(
            "UPDATE users SET password_hash = ? WHERE user_id = ?",
            [$passwordHash, $userId]
        );

        return $result > 0;
    }

    public function existsByUsername(string $username, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) as cnt FROM users WHERE username = ?";
        $params = [$username];

        if ($excludeId !== null) {
            $sql .= " AND user_id != ?";
            $params[] = $excludeId;
        }

        $row = $this->db->fetchAssociative($sql, $params);
        return (int) ($row['cnt'] ?? 0) > 0;
    }

    public function existsByEmail(string $email, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) as cnt FROM users WHERE email = ?";
        $params = [$email];

        if ($excludeId !== null) {
            $sql .= " AND user_id != ?";
            $params[] = $excludeId;
        }

        $row = $this->db->fetchAssociative($sql, $params);
        return (int) ($row['cnt'] ?? 0) > 0;
    }

    public function delete(int $id): bool
    {
        $result = $this->db->executeStatement("DELETE FROM users WHERE user_id = ?", [$id]);
        return $result > 0;
    }
}
