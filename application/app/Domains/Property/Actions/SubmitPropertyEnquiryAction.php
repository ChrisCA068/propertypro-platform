<?php

namespace App\Domains\Property\Actions;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Services\RegionalAgentMatcherService;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Domains\Property\Enums\EnquiryStatus;
use App\Domains\Property\Models\Property;
use App\Domains\Property\Models\PropertyEnquiry;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Support\SafeNotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubmitPropertyEnquiryAction
{
    public function __construct(
        private readonly RegionalAgentMatcherService $regionalMatcher,
    ) {}

    /**
     * Submits a property enquiry, auto-attributing to referral, sponsor, or regional territory agent.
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
        $assignmentSource = 'unassigned';
        $regionalMatch = null;

        // 1. Check referral code if prospect came via affiliate link
        if (! empty($data['referral_code'])) {
            $referringUser = User::where('referral_code', strtoupper(trim((string) $data['referral_code'])))->first();
            if (
                $referringUser
                && $referringUser->account_status === AccountStatus::ACTIVE
                && $referringUser->hasRole('agent')
                && $referringUser->agentProfile?->agent_status === AgentStatus::APPROVED
            ) {
                $assignedAgentId = $referringUser->id;
                $assignmentSource = 'referral';
            }
        }

        // 2. Fallback: If user is authenticated and has a direct sponsor who is an approved agent
        if (! $assignedAgentId && $user && $user->sponsor) {
            $sponsor = $user->sponsor;
            if (
                $sponsor->account_status === AccountStatus::ACTIVE
                && $sponsor->hasRole('agent')
                && $sponsor->agentProfile?->agent_status === AgentStatus::APPROVED
            ) {
                $assignedAgentId = $sponsor->id;
                $assignmentSource = 'sponsor';
            }
        }

        // 3. Regional Territory Matching only if assigned_agent_id remains null
        if (! $assignedAgentId) {
            $regionalMatch = $this->regionalMatcher->matchForProperty($property);
            if ($regionalMatch !== null) {
                $assignedAgentId = $regionalMatch['user']->id;
                $assignmentSource = 'regional_territory';
            }
        }

        return DB::transaction(function () use ($property, $data, $user, $assignedAgentId, $assignmentSource, $regionalMatch): PropertyEnquiry {
            $enquiry = PropertyEnquiry::create([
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

            $actorId = $user?->id;
            $ip = request()?->ip();
            $ua = request()?->userAgent();

            AuditLog::create([
                'actor_id'    => $actorId,
                'action'      => 'enquiry.created',
                'entity_type' => PropertyEnquiry::class,
                'entity_id'   => $enquiry->id,
                'old_values'  => null,
                'new_values'  => [
                    'property_id'       => $property->id,
                    'assigned_agent_id' => $assignedAgentId,
                    'assignment_source' => $assignmentSource,
                ],
                'ip_address'  => $ip,
                'user_agent'  => $ua,
                'created_at'  => now(),
            ]);

            if ($assignmentSource === 'regional_territory' && $regionalMatch !== null) {
                AuditLog::create([
                    'actor_id'    => $actorId,
                    'action'      => 'enquiry.regional_assigned',
                    'entity_type' => PropertyEnquiry::class,
                    'entity_id'   => $enquiry->id,
                    'old_values'  => null,
                    'new_values'  => [
                        'assigned_agent_id' => $assignedAgentId,
                        'territory_id'      => $regionalMatch['territory']->id,
                        'specificity'       => $regionalMatch['specificity'],
                    ],
                    'ip_address'  => $ip,
                    'user_agent'  => $ua,
                    'created_at'  => now(),
                ]);
            } elseif ($assignedAgentId === null) {
                AuditLog::create([
                    'actor_id'    => $actorId,
                    'action'      => 'enquiry.pending_regional_assignment',
                    'entity_type' => PropertyEnquiry::class,
                    'entity_id'   => $enquiry->id,
                    'old_values'  => null,
                    'new_values'  => ['property_id' => $property->id],
                    'ip_address'  => $ip,
                    'user_agent'  => $ua,
                    'created_at'  => now(),
                ]);
            }

            if ($assignedAgentId !== null) {
                $agentUser = User::find($assignedAgentId);
                if ($agentUser !== null) {
                    app(SafeNotificationDispatcher::class)->sendUnique($agentUser, new PlatformAlertNotification(
                        title: 'New Property Enquiry Assigned',
                        message: "A new enquiry for {$property->title} has been assigned to you.",
                        category: 'enquiry',
                        actionUrl: route('agent.dashboard'),
                        dedupKey: "enquiry:{$enquiry->id}:agent:{$assignedAgentId}",
                        entityType: PropertyEnquiry::class,
                        entityId: $enquiry->id,
                    ));
                }
            }

            return $enquiry;
        });
    }
}
