<?php

namespace App\Domains\LegalOwnership\Services;

use App\Domains\Investment\Models\Investment;
use App\Domains\LegalOwnership\Enums\DocumentAccessAction;
use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\LegalOwnership\Enums\OwnershipDocumentType;
use App\Domains\LegalOwnership\Enums\OwnershipStatus;
use App\Domains\LegalOwnership\Enums\OwnershipTransactionType;
use App\Domains\LegalOwnership\Exceptions\ConflictingOwnershipException;
use App\Domains\LegalOwnership\Exceptions\OwnershipAllocationExceededException;
use App\Domains\LegalOwnership\Exceptions\OwnershipNotTransferableException;
use App\Domains\LegalOwnership\Exceptions\PropertyLegalClearanceException;
use App\Domains\LegalOwnership\Exceptions\UnauthorizedDocumentAccessException;
use App\Domains\LegalOwnership\Models\OwnershipDocument;
use App\Domains\LegalOwnership\Models\OwnershipDocumentAccessLog;
use App\Domains\LegalOwnership\Models\PropertyOwnershipRecord;
use App\Domains\LegalOwnership\Models\PropertyOwnershipTransaction;
use App\Domains\LegalOwnership\Policies\OwnershipDocumentPolicy;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LegalOwnershipService
{
    /**
     * Create a proposed legal ownership allocation interest for an investor.
     * Enforces pessimistic locking, property legal clearance check, and 100% allocation ceiling.
     */
    public function allocateOwnershipInterest(
        Property $property,
        User $investor,
        float $percentage,
        ?int $unitsCount,
        float $acquisitionValue,
        User $performedBy,
        ?Investment $investment = null,
        string $legalInstrumentType = 'Deed of Sublease'
    ): PropertyOwnershipRecord {
        return DB::transaction(function () use (
            $property,
            $investor,
            $percentage,
            $unitsCount,
            $acquisitionValue,
            $performedBy,
            $investment,
            $legalInstrumentType
        ) {
            // 1. Pessimistic lock on property row
            $lockedProperty = Property::where('id', $property->id)->lockForUpdate()->firstOrFail();

            // 2. Validate Legal Due Diligence Clearance
            if ($lockedProperty->legal_clearance_status !== LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE) {
                throw new PropertyLegalClearanceException(
                    "Property [{$lockedProperty->title}] has clearance status '{$lockedProperty->legal_clearance_status->value}' and is not cleared for fractional sale."
                );
            }

            // 3. Check active allocations against 100% recognized ownership ceiling
            $currentAllocated = (float) PropertyOwnershipRecord::where('property_id', $lockedProperty->id)
                ->whereIn('status', [
                    OwnershipStatus::PROPOSED->value,
                    OwnershipStatus::PENDING_DOCUMENTATION->value,
                    OwnershipStatus::LEGALLY_CONFIRMED->value,
                ])
                ->lockForUpdate()
                ->sum('ownership_percentage');

            $newTotalAllocated = round($currentAllocated + $percentage, 6);

            if ($newTotalAllocated > 100.000000) {
                throw new OwnershipAllocationExceededException(
                    "Requested ownership allocation of {$percentage}% exceeds available property ownership. Current allocated: {$currentAllocated}%, proposed total: {$newTotalAllocated}% (Limit: 100.000000%)."
                );
            }

            // 4. Generate Certificate Number
            $certificateNumber = sprintf(
                'OWN-%04d-%s',
                $lockedProperty->id,
                strtoupper(Str::random(8))
            );

            // 5. Create Ownership Record
            $ownershipRecord = PropertyOwnershipRecord::create([
                'uuid'                 => (string) Str::uuid(),
                'certificate_number'   => $certificateNumber,
                'property_id'          => $lockedProperty->id,
                'user_id'              => $investor->id,
                'investment_id'        => $investment?->id,
                'ownership_percentage' => $percentage,
                'units_count'          => $unitsCount,
                'acquisition_value'    => $acquisitionValue,
                'acquisition_date'     => now(),
                'status'               => OwnershipStatus::PROPOSED,
                'legal_instrument_type'=> $legalInstrumentType,
            ]);

            // 6. Update property's allocated ownership meter
            $lockedProperty->update([
                'allocated_legal_ownership_percent' => $newTotalAllocated,
            ]);

            // 7. Log Auditable Transaction
            PropertyOwnershipTransaction::create([
                'uuid'                       => (string) Str::uuid(),
                'property_id'                => $lockedProperty->id,
                'to_ownership_record_id'     => $ownershipRecord->id,
                'to_user_id'                 => $investor->id,
                'transaction_type'           => OwnershipTransactionType::INITIAL_ACQUISITION,
                'ownership_percentage'       => $percentage,
                'units_count'                => $unitsCount,
                'consideration_amount'       => $acquisitionValue,
                'currency'                   => $lockedProperty->currency,
                'effective_date'             => now()->toDateString(),
                'performed_by_id'            => $performedBy->id,
                'audit_notes'                => "Initial fractional allocation of {$percentage}% under certificate {$certificateNumber}.",
            ]);

            return $ownershipRecord;
        });
    }

    /**
     * Transition status to pending documentation once legal deeds are drafted.
     */
    public function transitionToPendingDocumentation(
        PropertyOwnershipRecord $record,
        User $performedBy,
        ?string $notes = null
    ): PropertyOwnershipRecord {
        return DB::transaction(function () use ($record, $performedBy, $notes) {
            $record = PropertyOwnershipRecord::where('id', $record->id)->lockForUpdate()->firstOrFail();

            if ($record->status !== OwnershipStatus::PROPOSED) {
                throw new ConflictingOwnershipException("Cannot transition record in status {$record->status->value} to pending documentation.");
            }

            $record->update([
                'status' => OwnershipStatus::PENDING_DOCUMENTATION,
                'notes'  => $notes ?? $record->notes,
            ]);

            return $record->fresh();
        });
    }

    /**
     * Legally confirm ownership interest upon execution, stamping, and perfection of legal instruments.
     */
    public function confirmLegalOwnership(
        PropertyOwnershipRecord $record,
        User $performedBy,
        ?string $registrationRef = null,
        ?string $notes = null
    ): PropertyOwnershipRecord {
        return DB::transaction(function () use ($record, $performedBy, $registrationRef, $notes) {
            $record = PropertyOwnershipRecord::where('id', $record->id)->lockForUpdate()->firstOrFail();

            if (!in_array($record->status, [OwnershipStatus::PROPOSED, OwnershipStatus::PENDING_DOCUMENTATION], true)) {
                throw new ConflictingOwnershipException("Cannot confirm ownership for record in status {$record->status->value}.");
            }

            $record->update([
                'status'                       => OwnershipStatus::LEGALLY_CONFIRMED,
                'legal_registration_reference' => $registrationRef ?? $record->legal_registration_reference,
                'confirmed_at'                 => now(),
                'notes'                        => $notes ?? $record->notes,
            ]);

            return $record->fresh();
        });
    }

    /**
     * Transfer legally documented ownership interest to another investor.
     * Preserves historical records immutably and logs auditable transaction.
     */
    public function transferOwnership(
        PropertyOwnershipRecord $fromRecord,
        User $toUser,
        float $percentageToTransfer,
        float $considerationAmount,
        string $currency,
        User $performedBy,
        string $auditNotes,
        OwnershipTransactionType $type = OwnershipTransactionType::SECONDARY_TRANSFER
    ): PropertyOwnershipRecord {
        return DB::transaction(function () use (
            $fromRecord,
            $toUser,
            $percentageToTransfer,
            $considerationAmount,
            $currency,
            $performedBy,
            $auditNotes,
            $type
        ) {
            // Lock target records
            $fromRecord = PropertyOwnershipRecord::where('id', $fromRecord->id)->lockForUpdate()->firstOrFail();
            $property = Property::where('id', $fromRecord->property_id)->lockForUpdate()->firstOrFail();

            if (!$fromRecord->status->canTransfer()) {
                throw new OwnershipNotTransferableException(
                    "Ownership record {$fromRecord->certificate_number} is in status {$fromRecord->status->value} and cannot be transferred."
                );
            }

            $currentOwnerPercent = (float) $fromRecord->ownership_percentage;
            if ($percentageToTransfer > $currentOwnerPercent || $percentageToTransfer <= 0) {
                throw new OwnershipAllocationExceededException(
                    "Transfer percentage {$percentageToTransfer}% is invalid for available interest of {$currentOwnerPercent}%."
                );
            }

            $newCertNumber = sprintf('OWN-%04d-%s', $property->id, strtoupper(Str::random(8)));

            // 1. Create new ownership record for Transferee
            $toRecord = PropertyOwnershipRecord::create([
                'uuid'                 => (string) Str::uuid(),
                'certificate_number'   => $newCertNumber,
                'property_id'          => $property->id,
                'user_id'              => $toUser->id,
                'investment_id'        => null,
                'ownership_percentage' => $percentageToTransfer,
                'units_count'          => null,
                'acquisition_value'    => $considerationAmount,
                'acquisition_date'     => now(),
                'status'               => OwnershipStatus::LEGALLY_CONFIRMED,
                'legal_instrument_type'=> $fromRecord->legal_instrument_type,
                'confirmed_at'         => now(),
                'notes'                => "Acquired via transfer from Certificate {$fromRecord->certificate_number}.",
            ]);

            // 2. Handle Transferor record
            if (abs($currentOwnerPercent - $percentageToTransfer) < 0.000001) {
                // Full transfer: transition status to TRANSFERRED
                $fromRecord->update([
                    'status'                   => OwnershipStatus::TRANSFERRED,
                    'terminated_at'            => now(),
                    'transferred_to_record_id' => $toRecord->id,
                ]);
            } else {
                // Partial transfer: reduce transferor's remaining interest
                $remainingPercent = round($currentOwnerPercent - $percentageToTransfer, 6);
                $fromRecord->update([
                    'ownership_percentage' => $remainingPercent,
                    'notes'                => ($fromRecord->notes ? $fromRecord->notes . "\n" : '') .
                        "Transferred {$percentageToTransfer}% to User #{$toUser->id} (Cert {$newCertNumber}) on " . now()->toIso8601String(),
                ]);
            }

            // 3. Log Auditable Ownership Transaction
            PropertyOwnershipTransaction::create([
                'uuid'                       => (string) Str::uuid(),
                'property_id'                => $property->id,
                'from_ownership_record_id'   => $fromRecord->id,
                'to_ownership_record_id'     => $toRecord->id,
                'from_user_id'               => $fromRecord->user_id,
                'to_user_id'                 => $toUser->id,
                'transaction_type'           => $type,
                'ownership_percentage'       => $percentageToTransfer,
                'units_count'                => null,
                'consideration_amount'       => $considerationAmount,
                'currency'                   => $currency,
                'effective_date'             => now()->toDateString(),
                'performed_by_id'            => $performedBy->id,
                'audit_notes'                => $auditNotes,
            ]);

            return $toRecord;
        });
    }

    /**
     * Attach a secured legal document to the Ownership Document Vault.
     */
    public function attachDocument(
        PropertyOwnershipRecord $record,
        OwnershipDocumentType $type,
        string $title,
        string $filePath,
        string $fileHashSha256,
        string $mimeType,
        int $fileSizeBytes,
        User $uploader,
        bool $isExecuted = false
    ): OwnershipDocument {
        return OwnershipDocument::create([
            'uuid'                => (string) Str::uuid(),
            'ownership_record_id' => $record->id,
            'document_type'       => $type,
            'title'               => $title,
            'file_disk'           => 'private',
            'file_path'           => $filePath,
            'file_hash_sha256'    => $fileHashSha256,
            'mime_type'           => $mimeType,
            'file_size_bytes'     => $fileSizeBytes,
            'is_executed'         => $isExecuted,
            'executed_at'         => $isExecuted ? now() : null,
            'uploaded_by_id'      => $uploader->id,
        ]);
    }

    /**
     * Record an audit log entry for viewing or downloading an ownership document.
     */
    public function recordDocumentAccess(
        OwnershipDocument $document,
        User $user,
        DocumentAccessAction $action,
        string $ipAddress,
        string $userAgent,
        ?string $reason = null
    ): OwnershipDocumentAccessLog {
        $policy = new OwnershipDocumentPolicy();
        if (!$policy->view($user, $document)) {
            throw new UnauthorizedDocumentAccessException("User is not authorized to access document [{$document->title}].");
        }

        return OwnershipDocumentAccessLog::create([
            'document_id'   => $document->id,
            'user_id'       => $user->id,
            'ip_address'    => $ipAddress,
            'user_agent'    => $userAgent,
            'access_action' => $action,
            'access_reason' => $reason,
            'accessed_at'   => now(),
        ]);
    }
}
