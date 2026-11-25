<?php

namespace App\Domains\Referral\Services;

use App\Domains\Referral\Exceptions\CircularReferralException;
use App\Domains\Referral\Exceptions\SelfReferralException;
use App\Domains\Referral\Models\ReferralRelationship;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ReferralService
{
    /**
     * Resolves and locks a prospective sponsor by referral code.
     *
     * @param string|null $code
     * @return User|null
     * @throws ValidationException
     */
    public function resolveAndLockSponsor(?string $code): ?User
    {
        $code = trim((string)$code);
        if ($code === '') {
            return null;
        }

        $sponsor = User::where('referral_code', $code)
            ->lockForUpdate()
            ->first();

        if (! $sponsor) {
            throw ValidationException::withMessages([
                'ref' => 'The referral code provided is invalid or does not exist.',
            ]);
        }

        return $sponsor;
    }

    /**
     * Builds the three-generation closure tree relationships atomically.
     *
     * @param User $sponsor
     * @param User $newUser
     * @return void
     * @throws SelfReferralException
     * @throws CircularReferralException
     */
    public function buildClosureTree(User $sponsor, User $newUser): void
    {
        // 1. Guard against self-referral
        if ($sponsor->id === $newUser->id) {
            throw new SelfReferralException('A user cannot be their own referral sponsor.');
        }

        // 2. Guard against circular referrals
        $isCircular = ReferralRelationship::where('ancestor_id', $newUser->id)
            ->where('descendant_id', $sponsor->id)
            ->exists();

        if ($isCircular) {
            throw new CircularReferralException('Circular referral genealogy is strictly prohibited.');
        }

        // 3. Insert Generation 1 (Direct Upline)
        ReferralRelationship::create([
            'ancestor_id'   => $sponsor->id,
            'descendant_id' => $newUser->id,
            'depth'         => 1,
        ]);

        // 4. Fetch sponsor's existing ancestors for Depth 2 and Depth 3
        $maxGenerations = config('propertypro.referral.max_generations', 3);
        $sponsorAncestors = ReferralRelationship::where('descendant_id', $sponsor->id)
            ->whereIn('depth', [1, 2])
            ->orderBy('depth')
            ->get();

        foreach ($sponsorAncestors as $ancestor) {
            $newDepth = $ancestor->depth + 1; // 1 becomes 2, 2 becomes 3

            if ($newDepth <= $maxGenerations) {
                ReferralRelationship::create([
                    'ancestor_id'   => $ancestor->ancestor_id,
                    'descendant_id' => $newUser->id,
                    'depth'         => $newDepth,
                ]);
            }
        }
    }

    /**
     * Generates a collision-resistant referral code.
     *
     * @return string
     * @throws RuntimeException
     */
    public function generateUniqueCode(): string
    {
        $alphabet = config('propertypro.referral.alphabet', '23456789ABCDEFGHJKMNPQRSTUVWXYZ');
        $length = config('propertypro.referral.code_length', 8);
        $maxIndex = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, $maxIndex)];
            }

            if (! User::where('referral_code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Unable to generate unique referral code after 10 attempts.');
    }
}
