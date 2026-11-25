<?php

namespace App\Domains\Property\Actions;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Property\Enums\EnquiryStatus;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyEnquiry;
use App\Models\User;
use Illuminate\Support\Str;

class SubmitPropertyEnquiryAction
{
    /**
     * Submits a property enquiry, auto-attributing to the referring agent if available.
     *
     * @param Property $property
     * @param array{
     *     first_name: string,
     *     last_name: string,
     *     email: string,
     *     phone?: string|null,
     *     message: string,
     *     referral_code?: string|null,
     * } $data
     * @param User|null $user
     * @return PropertyEnquiry
     */
    public function execute(Property $property, array $data, ?User $user = null): PropertyEnquiry
    {
        $assignedAgentId = null;

        // 1. Check referral code if prospect came via affiliate link
        if (! empty($data['referral_code'])) {
            $referringUser = User::where('referral_code', strtoupper(trim((string)$data['referral_code'])))->first();
            if ($referringUser && $referringUser->hasRole('agent') && $referringUser->agentProfile?->agent_status === AgentStatus::APPROVED) {
                $assignedAgentId = $referringUser->id;
            }
        }

        // 2. Fallback: If user is authenticated and has a direct sponsor who is an approved agent
        if (! $assignedAgentId && $user && $user->sponsor) {
            $sponsor = $user->sponsor;
            if ($sponsor->hasRole('agent') && $sponsor->agentProfile?->agent_status === AgentStatus::APPROVED) {
                $assignedAgentId = $sponsor->id;
            }
        }

        return PropertyEnquiry::create([
            'uuid'              => (string) Str::uuid(),
            'property_id'       => $property->id,
            'user_id'           => $user?->id,
            'assigned_agent_id' => $assignedAgentId,
            'first_name'        => $data['first_name'],
            'last_name'         => $data['last_name'],
            'email'             => strtolower(trim($data['email'])),
            'phone'             => $data['phone'] ?? null,
            'message'           => $data['message'],
            'status'            => EnquiryStatus::NEW,
            'admin_notes'       => null,
        ]);
    }
}
