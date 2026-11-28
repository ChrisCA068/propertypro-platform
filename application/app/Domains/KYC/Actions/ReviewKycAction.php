<?php

namespace App\Domains\KYC\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycDocument;
use App\Domains\KYC\Models\KycProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewKycAction
{
    /**
     * Execute concurrency-locked compliance decision on a user's KYC profile and documents.
     */
    public function execute(
        KycProfile $kycProfile,
        KycStatus $newStatus,
        User $reviewer,
        ?string $notes = null
    ): KycProfile {
        return DB::transaction(function () use ($kycProfile, $newStatus, $reviewer, $notes) {
            $profile = KycProfile::where('id', $kycProfile->id)->lockForUpdate()->firstOrFail();
            $oldStatus = $profile->kyc_status;

            $profile->update([
                'kyc_status'     => $newStatus,
                'reviewed_by_id' => $reviewer->id,
                'reviewed_at'    => now(),
                'reviewer_notes' => $notes,
            ]);

            if ($newStatus === KycStatus::APPROVED) {
                KycDocument::where('kyc_profile_id', $profile->id)->update([
                    'document_status'  => 'approved',
                    'rejection_reason' => null,
                ]);
            } elseif (in_array($newStatus, [KycStatus::REJECTED, KycStatus::CORRECTION_REQUIRED], true)) {
                KycDocument::where('kyc_profile_id', $profile->id)
                    ->where('document_status', 'pending_review')
                    ->update([
                        'document_status'  => $newStatus->value,
                        'rejection_reason' => $notes,
                    ]);
            }

            AuditLog::create([
                'actor_id'    => $reviewer->id,
                'action'      => 'kyc_reviewed',
                'entity_type' => KycProfile::class,
                'entity_id'   => $profile->id,
                'old_values'  => ['kyc_status' => $oldStatus->value],
                'new_values'  => [
                    'kyc_status'     => $newStatus->value,
                    'reviewer_notes' => $notes,
                ],
                'ip_address'  => request()?->ip(),
                'user_agent'  => request()?->userAgent(),
            ]);

            return $profile->fresh(['documents', 'user', 'reviewer']);
        });
    }
}
