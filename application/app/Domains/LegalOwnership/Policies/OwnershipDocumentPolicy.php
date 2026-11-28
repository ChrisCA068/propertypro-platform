<?php

namespace App\Domains\LegalOwnership\Policies;

use App\Domains\LegalOwnership\Models\OwnershipDocument;
use App\Models\User;

class OwnershipDocumentPolicy
{
    /**
     * Determine whether the user can view or download the ownership document.
     */
    public function view(User $user, OwnershipDocument $document): bool
    {
        // Super Admins, Compliance Officers, and authorized property/legal personnel have access
        if ($user->hasRole('super_admin') || $user->can('view_audit_logs') || $user->can('review_kyc') || $user->can('manage_properties')) {
            return true;
        }

        // The investor holding the specific ownership interest can view their own documents
        $record = $document->ownershipRecord;
        if ($record && (int) $record->user_id === (int) $user->id) {
            return true;
        }

        return false;
    }

    public function download(User $user, OwnershipDocument $document): bool
    {
        return $this->view($user, $document);
    }
}
