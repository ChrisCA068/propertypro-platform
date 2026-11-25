<?php

namespace App\Domains\Auth\Support;

use InvalidArgumentException;
use Spatie\Permission\Models\Role;

class RoleNormalizer
{
    /**
     * Normalizes an array of role representations (names, IDs, Role objects) into a unique array of verified role names.
     *
     * @param array<int|string|Role> $roles
     * @return array<string>
     * @throws InvalidArgumentException
     */
    public static function normalize(array $roles): array
    {
        $allExistingRoles = Role::pluck('name', 'id')->all(); // [id => name]
        $validNames = array_values($allExistingRoles);

        $normalized = [];

        foreach ($roles as $role) {
            if ($role instanceof Role) {
                $name = $role->name;
            } elseif (is_numeric($role)) {
                $id = (int) $role;
                if (! isset($allExistingRoles[$id])) {
                    throw new InvalidArgumentException("Role ID [{$id}] does not exist in the system.");
                }
                $name = $allExistingRoles[$id];
            } elseif (is_string($role)) {
                $name = trim($role);
                if (! in_array($name, $validNames, true)) {
                    throw new InvalidArgumentException("Role name [{$name}] does not exist in the system.");
                }
            } else {
                throw new InvalidArgumentException("Invalid role representation provided. Expected string, ID, or Role model.");
            }

            $normalized[] = $name;
        }

        return array_values(array_unique($normalized));
    }
}
