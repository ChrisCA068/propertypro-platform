<?php

namespace App\Domains\KYC\Actions;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\KYC\Enums\KycDocumentType;
use App\Domains\KYC\Enums\KycStatus;
use App\Domains\KYC\Models\KycDocument;
use App\Domains\KYC\Models\KycProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SubmitUserKycAction
{
    /**
     * Store or replace an uploaded KYC document for an authenticated user on private_kyc storage
     * and optionally transition KYC profile status to pending_review.
     */
    public function uploadDocument(
        User $user,
        string $documentType,
        UploadedFile $file,
        ?string $documentNumber = null
    ): KycDocument {
        $docTypeEnum = KycDocumentType::from($documentType);

        return DB::transaction(function () use ($user, $docTypeEnum, $file, $documentNumber) {
            $profile = KycProfile::firstOrCreate(
                ['user_id' => $user->id],
                ['kyc_status' => KycStatus::UNSUBMITTED, 'verification_level' => 'tier_1']
            );

            $existing = KycDocument::where('kyc_profile_id', $profile->id)
                ->where('document_type', $docTypeEnum->value)
                ->first();

            $path = $file->store("users/{$user->id}/kyc", 'private_kyc');

            if ($existing) {
                if ($existing->file_path && Storage::disk($existing->file_disk ?: 'private_kyc')->exists($existing->file_path)) {
                    Storage::disk($existing->file_disk ?: 'private_kyc')->delete($existing->file_path);
                }

                $existing->update([
                    'file_disk'                 => 'private_kyc',
                    'file_path'                 => $path,
                    'file_mime_type'            => $file->getMimeType() ?: $file->getClientMimeType(),
                    'file_size_bytes'           => $file->getSize(),
                    'document_number_encrypted' => $documentNumber !== null && $documentNumber !== '' ? $documentNumber : $existing->document_number_encrypted,
                    'document_status'           => 'pending_review',
                    'rejection_reason'          => null,
                ]);

                $doc = $existing->fresh();
            } else {
                $doc = KycDocument::create([
                    'kyc_profile_id'            => $profile->id,
                    'document_type'             => $docTypeEnum->value,
                    'document_number_encrypted' => $documentNumber ?: null,
                    'file_disk'                 => 'private_kyc',
                    'file_path'                 => $path,
                    'file_mime_type'            => $file->getMimeType() ?: $file->getClientMimeType(),
                    'file_size_bytes'           => $file->getSize(),
                    'document_status'           => 'pending_review',
                ]);
            }

            if ($docTypeEnum === KycDocumentType::NIN_EVIDENCE && $documentNumber) {
                $profile->update([
                    'nin_hash' => hash_hmac('sha256', preg_replace('/\D/', '', $documentNumber), (string) config('app.key')),
                ]);
            }

            return $doc;
        });
    }

    /**
     * Mark the user's KYC profile as submitted for compliance verification.
     */
    public function submitForReview(User $user): KycProfile
    {
        return DB::transaction(function () use ($user) {
            $profile = KycProfile::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $profile->update([
                'kyc_status'   => KycStatus::PENDING_REVIEW,
                'submitted_at' => now(),
            ]);

            AuditLog::create([
                'actor_id'    => $user->id,
                'action'      => 'kyc_submitted_for_review',
                'entity_type' => KycProfile::class,
                'entity_id'   => $profile->id,
                'new_values'  => ['kyc_status' => KycStatus::PENDING_REVIEW->value],
                'ip_address'  => request()?->ip(),
                'user_agent'  => request()?->userAgent(),
            ]);

            return $profile->fresh(['documents']);
        });
    }
}
