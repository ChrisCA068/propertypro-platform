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
        // Super Admins, Compliance Officers, and authorized legal personnel have access
        if ($user->hasRole('super_admin') || $user->can('audit_financial_ledger') || $user->can('verify_kyc')) {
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
