<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can manage roles.
     */
    public function manageRoles(User $actor): bool
    {
        return $actor->hasPermissionTo('manage_roles') || $actor->hasRole('super_admin');
    }

    /**
     * Determine whether the user can assign a specific role.
     */
    public function assignRole(User $actor, User $target, string $role): bool
    {
        if ($role === 'super_admin') {
            return $actor->hasRole('super_admin');
        }

        return $actor->hasPermissionTo('manage_roles') || $actor->hasRole('super_admin');
    }

    /**
     * Determine whether the user can delete the target user.
     */
    public function delete(User $actor, User $target): bool
    {
        // An ordinary admin cannot delete a super admin
        if ($target->hasRole('super_admin') && ! $actor->hasRole('super_admin')) {
            return false;
        }

        return $actor->hasPermissionTo('manage_users') || $actor->hasRole('super_admin');
    }
}
