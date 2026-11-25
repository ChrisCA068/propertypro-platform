<?php

namespace App\Domains\Property\Actions;

use App\Domains\Property\Enums\InspectionStatus;
use App\Domains\Property\Models\PropertyInspection;
use App\Models\User;

class UpdateInspectionStatusAction
{
    /**
     * Update an inspection booking's operational status.
     *
     * @param PropertyInspection $inspection
     * @param InspectionStatus $status
     * @param User $actor
     * @param string|null $adminNotes
     * @return PropertyInspection
     */
    public function execute(
        PropertyInspection $inspection,
        InspectionStatus $status,
        User $actor,
        ?string $adminNotes = null
    ): PropertyInspection {
        $update = [
            'status' => $status,
        ];

        if ($status === InspectionStatus::CONFIRMED && ! $inspection->confirmed_at) {
            $update['confirmed_by_id'] = $actor->id;
            $update['confirmed_at'] = now();
        }

        if ($adminNotes !== null) {
            $update['admin_notes'] = $adminNotes;
        }

        $inspection->update($update);

        return $inspection->fresh();
    }
}
