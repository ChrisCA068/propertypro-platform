<?php

namespace App\Domains\Agent\Actions;

use App\Domains\Agent\Enums\AgentStatus;
use App\Domains\Agent\Events\AgentReviewedEvent;
use App\Domains\Agent\Models\AgentProfile;
use App\Domains\Audit\Models\AuditLog;
use App\Domains\Auth\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewAgentAction
{
    /**
     * Executes atomic, concurrency-locked review of an agent's application.
     *
     * @param AgentProfile $agentProfile
     * @param AgentStatus $newStatus
     * @param User $adminUser
     * @param string|null $feedback
     * @return AgentProfile
     */
    public function execute(
        AgentProfile $agentProfile,
        AgentStatus $newStatus,
        User $adminUser,
        ?string $feedback = null
    ): AgentProfile {
        return DB::transaction(function () use ($agentProfile, $newStatus, $adminUser, $feedback) {
            // 1. Pessimistic lock on agent profile row
            $profile = AgentProfile::where('id', $agentProfile->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldStatus = $profile->agent_status;

            // 2. Idempotency guard: If already in requested status, return early
            if ($oldStatus === $newStatus) {
                return $profile;
            }

            // 3. Update agent profile attributes
            $profile->update([
                'agent_status'   => $newStatus,
                'reviewed_by_id' => $adminUser->id,
                'reviewed_at'    => now(),
                'admin_feedback' => $feedback,
            ]);

            // 4. If approving, ensure user account is ACTIVE and has agent role
            if ($newStatus === AgentStatus::APPROVED) {
                $user = User::where('id', $profile->user_id)->lockForUpdate()->firstOrFail();
                $user->update(['account_status' => AccountStatus::ACTIVE]);

                if (! $user->hasRole('agent')) {
                    $user->assignRole('agent');
                }
            }

            // 5. Record administrative audit log
            AuditLog::create([
                'actor_id'    => $adminUser->id,
                'action'      => 'agent_review_updated',
                'entity_type' => AgentProfile::class,
                'entity_id'   => $profile->id,
                'old_values'  => ['agent_status' => $oldStatus->value],
                'new_values'  => [
                    'agent_status'   => $newStatus->value,
                    'admin_feedback' => $feedback,
                ],
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent(),
            ]);

            // 6. Guarantee side effects execute strictly post-commit
            DB::afterCommit(function () use ($profile, $oldStatus, $newStatus) {
                event(new AgentReviewedEvent($profile, $oldStatus, $newStatus));
            });

            return $profile;
        });
    }
}
