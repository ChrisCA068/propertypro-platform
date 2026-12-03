<?php

namespace App\Policies;

use App\Domains\Investment\Models\Instalment;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class InstalmentPolicy
{
    use HandlesAuthorization;

    /**
     * Determine if the user can view the instalment.
     */
    public function view(User $user, Instalment $instalment): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin'])
            || (int) $instalment->investment?->user_id === (int) $user->id;
    }

    /**
     * Determine if the user can initiate payment for the instalment.
     */
    public function pay(User $user, Instalment $instalment): bool
    {
        return (int) $instalment->investment?->user_id === (int) $user->id
            && $instalment->isPayable();
    }
}
