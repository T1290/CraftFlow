<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * User entity - represents a system user account.
 */
class User
{
    public ?int $userId = null;
    public string $fullName;
    public string $username;
    public ?string $email = null;
    public ?string $phoneNumber = null;
    public string $passwordHash;
    public string $role; // 'MANAGER', 'WORKER', 'CUSTOMER'
    public string $accountStatus; // 'ACTIVE', 'INACTIVE'
    public ?string $createdAt = null;

    public function __construct(
        string $fullName,
        string $username,
        string $role = 'CUSTOMER',
        string $passwordHash = '',
        ?string $email = null,
        ?string $phoneNumber = null,
        string $accountStatus = 'ACTIVE'
    ) {
        $this->fullName = $fullName;
        $this->username = $username;
        $this->role = $role;
        $this->passwordHash = $passwordHash;
        $this->email = $email;
        $this->phoneNumber = $phoneNumber;
        $this->accountStatus = $accountStatus;
    }

    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'full_name' => $this->fullName,
            'username' => $this->username,
            'email' => $this->email,
            'phone_number' => $this->phoneNumber,
            'role' => $this->role,
            'account_status' => $this->accountStatus,
            'created_at' => $this->createdAt,
        ];
    }

    public static function fromArray(array $data): self
    {
        $user = new self(
            fullName: $data['full_name'],
            username: $data['username'],
            role: $data['role'] ?? 'CUSTOMER',
            passwordHash: $data['password_hash'] ?? '',
            email: $data['email'] ?? null,
            phoneNumber: $data['phone_number'] ?? null,
            accountStatus: $data['account_status'] ?? 'ACTIVE'
        );
        $user->userId = $data['user_id'] ?? null;
        $user->createdAt = $data['created_at'] ?? null;
        return $user;
    }
}
