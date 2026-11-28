<?php

namespace App\Domains\Partner\Services;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PartnerVerificationService
{
    public function verify(
        Partner $partner,
        PartnerVerificationStatus $newStatus,
        User $actor,
    ): Partner {
        return DB::transaction(function () use ($partner, $newStatus, $actor): Partner {
            $locked = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            $oldStatus = $locked->verification_status;

            if ($oldStatus === $newStatus) {
                return $locked;
            }

            $locked->update([
                'verification_status' => $newStatus,
                'verified_by_id'      => $actor->id,
                'verified_at'         => $newStatus === PartnerVerificationStatus::VERIFIED ? now() : $locked->verified_at,
            ]);

            AuditLog::create([
                'actor_id'    => $actor->id,
                'action'      => 'partner.verification_updated',
                'entity_type' => Partner::class,
                'entity_id'   => $locked->id,
                'old_values'  => ['verification_status' => $oldStatus->value],
                'new_values'  => ['verification_status' => $newStatus->value],
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent(),
                'created_at'  => now(),
            ]);

            return $locked->fresh();
        });
    }
}
