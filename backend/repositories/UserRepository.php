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

        return (int) $this->db->lastInsertId('users_user_id_seq');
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

    /**
     * Store a hashed email-verification token with an expiry computed from DB NOW().
     */
    public function storeEmailVerificationToken(int $userId, string $tokenHash, int $ttlHours = 24): bool
    {
        $ttl = max(1, (int) $ttlHours);
        $isPg = str_contains(get_class($this->db->getDatabasePlatform()), 'PostgreSQL');
        $expr = $isPg
            ? "NOW() + ({$ttl} * INTERVAL '1 hour')"
            : "DATE_ADD(NOW(), INTERVAL {$ttl} HOUR)";

        return $this->db->executeStatement(
            "UPDATE users
             SET email_verification_token_hash = ?,
                 email_verification_expires = {$expr}
             WHERE user_id = ?",
            [$tokenHash, $userId]
        ) > 0;
    }

    /**
     * Find a user by email-verification token hash.
     * Returns eligibility fields only — never password_hash.
     *
     * @return array{user_id: int, full_name: string, email: string, account_status: string, email_verified: int, is_expired: int}|null
     */
    public function findByVerificationTokenHash(string $tokenHash): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT
                user_id,
                full_name,
                email,
                account_status,
                email_verified,
                (email_verification_expires IS NULL OR email_verification_expires <= NOW()) AS is_expired
             FROM users
             WHERE email_verification_token_hash = ?
             LIMIT 1',
            [$tokenHash]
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
            'is_expired' => (int) $row['is_expired'],
        ];
    }

    /**
     * Mark the user's email as verified and clear the verification token.
     */
    public function markEmailVerified(int $userId): bool
    {
        return $this->db->executeStatement(
            'UPDATE users
             SET email_verified = 1,
                 email_verification_token_hash = NULL,
                 email_verification_expires = NULL
             WHERE user_id = ?',
            [$userId]
        ) > 0;
    }

    /**
     * Clear any pending verification token without marking verified
     * (used when issuing a fresh token).
     */
    public function clearEmailVerificationToken(int $userId): bool
    {
        return $this->db->executeStatement(
            'UPDATE users
             SET email_verification_token_hash = NULL,
                 email_verification_expires = NULL
             WHERE user_id = ?',
            [$userId]
        ) > 0;
    }

    /**
     * Return email-verification eligibility fields for a user by ID.
     * Never selects password_hash.
     *
     * @return array{user_id: int, full_name: string, email: string, account_status: string, email_verified: int}|null
     */
    public function findEligibilityForVerification(int $userId): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT user_id, full_name, email, account_status, email_verified
             FROM users
             WHERE user_id = ?
             LIMIT 1',
            [$userId]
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

    /**
     * Mark a user's email as unverified and clear any pending token
     * (used when the email address itself changes).
     */
    public function markEmailUnverified(int $userId): bool
    {
        return $this->db->executeStatement(
            'UPDATE users
             SET email_verified = 0,
                 email_verification_token_hash = NULL,
                 email_verification_expires = NULL
             WHERE user_id = ?',
            [$userId]
        ) > 0;
    }

    /**
     * Update self-service profile fields only.
     * username, role, account_status and password_hash are never touched here.
     */
    public function updateProfile(int $userId, string $fullName, ?string $email, ?string $phoneNumber): bool
    {
        return $this->db->executeStatement(
            'UPDATE users SET full_name = ?, email = ?, phone_number = ? WHERE user_id = ?',
            [$fullName, $email, $phoneNumber, $userId]
        ) > 0;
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
