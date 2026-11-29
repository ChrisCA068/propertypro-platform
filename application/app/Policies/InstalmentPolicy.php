<?php

namespace App\Policies;

use App\Models\User;
use App\Domains\Investment\Models\Instalment;
use Illuminate\Auth\Access\HandlesAuthorization;

class InstalmentPolicy
{
    use HandlesAuthorization;

    /**
     * Determine if the user can view the instalment.
     */
    public function view(User $user, Instalment $instalment): bool
    {
        // Investor may view their own instalments; admins can view all.
        return $user->hasRole('admin') || $instalment->investment->user_id === $user->id;
    }

    /**
     * Determine if the user can pay the instalment.
     */
    public function pay(User $user, Instalment $instalment): bool
    {
        // Same rule as view – only the owner (or admin) may attempt payment.
        return $this->view($user, $instalment) && $instalment->status !== 'paid';
    }
}
