<?php

namespace App\Domains\LegalOwnership\Services;

use App\Domains\LegalOwnership\Enums\LegalClearanceStatus;
use App\Domains\Property\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PropertyLegalClearanceService
{
    /**
     * Clear a property for fractional sales following verified legal due diligence.
     */
    public function clearForFractionalSale(
        Property $property,
        User $legalCounsel,
        array $titleData
    ): Property {
        return DB::transaction(function () use ($property, $legalCounsel, $titleData) {
            $lockedProperty = Property::where('id', $property->id)->lockForUpdate()->firstOrFail();

            $lockedProperty->update([
                'legal_clearance_status'     => LegalClearanceStatus::CLEARED_FOR_FRACTIONAL_SALE,
                'title_document_type'        => $titleData['title_document_type'] ?? $lockedProperty->title_document_type,
                'title_registration_number'  => $titleData['title_registration_number'] ?? $lockedProperty->title_registration_number,
                'issuing_land_registry'      => $titleData['issuing_land_registry'] ?? $lockedProperty->issuing_land_registry,
                'regulatory_framework_notes' => $titleData['regulatory_framework_notes'] ?? $lockedProperty->regulatory_framework_notes,
                'legal_counsel_signoff_by'   => $legalCounsel->id,
                'legal_cleared_at'           => now(),
            ]);

            return $lockedProperty->fresh();
        });
    }

    /**
     * Place a property on legal compliance hold.
     */
    public function placeOnLegalHold(Property $property, User $actor, string $reason): Property
    {
        return DB::transaction(function () use ($property, $reason) {
            $lockedProperty = Property::where('id', $property->id)->lockForUpdate()->firstOrFail();

            $notes = $lockedProperty->regulatory_framework_notes ? $lockedProperty->regulatory_framework_notes . "\n[HOLD]: " . $reason : "[HOLD]: " . $reason;

            $lockedProperty->update([
                'legal_clearance_status'     => LegalClearanceStatus::RESTRICTED_LEGAL_HOLD,
                'regulatory_framework_notes' => $notes,
            ]);

            return $lockedProperty->fresh();
        });
    }
}
