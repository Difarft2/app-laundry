<?php

namespace App\Services\V2\Shared;

use App\Models\User;

final class BiAccessService
{
    /**
     * @param  string|list<string>  $permissions
     */
    public function allow(User $user, string|array $permissions): void
    {
        foreach ((array) $permissions as $permission) {
            abort_unless($user->hasPermissionTo($permission), 403, "Izin {$permission} diperlukan.");
        }
    }

    /**
     * @param  string|list<string>  $permissions
     */
    public function has(User $user, string|array $permissions): bool
    {
        foreach ((array) $permissions as $permission) {
            if (! $user->hasPermissionTo($permission)) {
                return false;
            }
        }

        return true;
    }

    public function ownerOnly(User $user): void
    {
        abort_unless($user->hasRole('owner'), 403, 'Tindakan ini hanya untuk Owner.');
    }
}
