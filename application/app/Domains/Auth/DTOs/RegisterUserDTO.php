<?php

namespace App\Domains\Auth\DTOs;

class RegisterUserDTO
{
    /**
     * @param string $firstName
     * @param string $lastName
     * @param string $email
     * @param string $password
     * @param string|null $phone
     * @param string $role 'investor' or 'agent'
     * @param string|null $sponsorCode
     * @param array<string, mixed> $agentDetails
     * @param array<string, mixed> $profileDetails
     */
    public function __construct(
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $email,
        public readonly string $password,
        public readonly ?string $phone = null,
        public readonly string $role = 'investor',
        public readonly ?string $sponsorCode = null,
        public readonly array $agentDetails = [],
        public readonly array $profileDetails = [],
    ) {}

    /**
     * Creates DTO from request array.
     *
     * @param array<string, mixed> $data
     * @param string $role
     * @return self
     */
    public static function fromArray(array $data, string $role = 'investor'): self
    {
        return new self(
            firstName: trim((string)($data['first_name'] ?? '')),
            lastName: trim((string)($data['last_name'] ?? '')),
            email: trim((string)($data['email'] ?? '')),
            password: (string)($data['password'] ?? ''),
            phone: isset($data['phone']) && trim((string)$data['phone']) !== '' ? trim((string)$data['phone']) : null,
            role: $role,
            sponsorCode: isset($data['ref']) && trim((string)$data['ref']) !== '' ? trim((string)$data['ref']) : null,
            agentDetails: $data['agent_details'] ?? [],
            profileDetails: $data['profile_details'] ?? [],
        );
    }
}
