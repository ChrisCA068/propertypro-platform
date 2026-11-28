<?php

namespace App\Domains\Auth\Actions;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Auth\DTOs\RegisterUserDTO;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Auth\Enums\PublicRegistrationRole;
use App\Domains\Auth\Exceptions\InvalidRegistrationRoleException;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycProfile;
use App\Domains\Referral\Services\ReferralService;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RegisterUserAction
{
    public function __construct(
        protected ReferralService $referralService
    ) {}

    /**
     * Executes unified registration atomically for both Investors and Agents.
     *
     * @param RegisterUserDTO $dto
     * @return User
     * @throws InvalidRegistrationRoleException
     */
    public function execute(RegisterUserDTO $dto): User
    {
        // 1. Strict public registration role whitelist guard
        if (! in_array($dto->role, PublicRegistrationRole::values(), true)) {
            throw new InvalidRegistrationRoleException(
                "Privileged role [{$dto->role}] cannot be assigned via public registration."
            );
        }

        return DB::transaction(function () use ($dto) {
            // 2. Resolve and lock prospective sponsor if referral code provided
            $sponsor = $this->referralService->resolveAndLockSponsor($dto->sponsorCode);

            // 3. Create core User record (UUID & referral code generated via model hooks)
            $user = User::create([
                'first_name'          => $dto->firstName,
                'last_name'           => $dto->lastName,
                'email'               => $dto->email,
                'phone'               => $dto->phone,
                'date_of_birth'       => $dto->profileDetails['date_of_birth'] ?? null,
                'residential_address' => $dto->profileDetails['residential_address'] ?? null,
                'state'               => $dto->profileDetails['state'] ?? null,
                'lga'                 => $dto->profileDetails['lga'] ?? null,
                'city'                => $dto->profileDetails['city'] ?? null,
                'nationality'         => $dto->profileDetails['nationality'] ?? 'Nigeria',
                'profile_photo_disk'  => $dto->profileDetails['profile_photo_disk'] ?? null,
                'profile_photo_path'  => $dto->profileDetails['profile_photo_path'] ?? null,
                'password'            => Hash::make($dto->password),
                'referred_by_id'      => $sponsor?->id,
                'account_status'      => AccountStatus::ACTIVE,
            ]);

            // 4. Assign validated role
            $user->assignRole($dto->role);

            // 5. Build 3-generation referral genealogy closure tree if sponsor exists
            if ($sponsor) {
                $this->referralService->buildClosureTree($sponsor, $user);
            }

            // 6. Initialize Agent Profile if registering as an agent
            if ($dto->role === PublicRegistrationRole::AGENT->value) {
                AgentProfile::create([
                    'user_id'                     => $user->id,
                    'agency_name'                 => $dto->agentDetails['agency_name'] ?? null,
                    'license_number'              => $dto->agentDetails['license_number'] ?? null,
                    'business_address'            => $dto->agentDetails['business_address'] ?? ($dto->profileDetails['residential_address'] ?? null),
                    'city'                        => $dto->agentDetails['city'] ?? ($dto->profileDetails['city'] ?? null),
                    'state'                       => $dto->agentDetails['state'] ?? ($dto->profileDetails['state'] ?? null),
                    'country'                     => $dto->agentDetails['country'] ?? ($dto->profileDetails['nationality'] ?? 'Nigeria'),
                    'bank_name'                   => $dto->agentDetails['bank_name'] ?? null,
                    'bank_code'                   => $dto->agentDetails['bank_code'] ?? null,
                    'account_number_encrypted'    => $dto->agentDetails['account_number'] ?? null,
                    'account_number_last4'        => isset($dto->agentDetails['account_number'])
                        ? substr((string) $dto->agentDetails['account_number'], -4)
                        : null,
                    'account_name'                => $dto->agentDetails['account_name'] ?? null,
                    'bank_verification_status'    => $dto->agentDetails['bank_verification_status'] ?? 'unverified',
                    'bank_verified_at'            => $dto->agentDetails['bank_verified_at'] ?? null,
                    'bank_verification_reference' => $dto->agentDetails['bank_verification_reference'] ?? null,
                    'agent_status'                => AgentStatus::PENDING_REVIEW,
                    'submitted_at'                => now(),
                ]);
            }

            // 7. Initialize baseline KYC Profile (Unsubmitted until KYC documents uploaded)
            KycProfile::create([
                'user_id'            => $user->id,
                'kyc_status'         => KycStatus::UNSUBMITTED,
                'verification_level' => 'tier_1',
            ]);

            // 8. Dispatch side effect event after transaction commit
            DB::afterCommit(function () use ($user) {
                event(new Registered($user));
            });

            return $user;
        });
    }
}
