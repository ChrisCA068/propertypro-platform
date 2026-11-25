<?php

namespace App\Policies;

use App\Domains\KYC\Models\KycDocument;
use App\Models\User;

class KycDocumentPolicy
{
    /**
     * Determine whether the user can view/stream the KYC document.
     */
    public function view(User $actor, KycDocument $document): bool
    {
        // 1. Super admin always allowed
        if ($actor->hasRole('super_admin')) {
            return true;
        }

        // 2. Compliance / Admin review permission
        if ($actor->hasPermissionTo('review_kyc')) {
            return true;
        }

        // 3. Document owner allowed
        return $actor->id === $document->kycProfile->user_id;
    }
}
