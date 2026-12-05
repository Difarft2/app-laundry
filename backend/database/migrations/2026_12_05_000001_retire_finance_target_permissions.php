<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * FinanceTarget is retired as an active feature.
 *
 * Removes the now-unused `bi.finance.target.*` permissions and revokes any
 * grants. This does NOT drop the `finance_targets` table, does NOT touch
 * historical `finance_target_revisions`, and does NOT modify or delete any
 * historical target data. No historical migration is altered.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const RETIRED = [
        'bi.finance.target.view',
        'bi.finance.target.manage',
    ];

    public function up(): void
    {
        $permissionTable = config('permission.table_names.permissions', 'permissions');
        $rolePivot = config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $userPivot = config('permission.table_names.model_has_permissions', 'model_has_permissions');

        $ids = DB::table($permissionTable)
            ->whereIn('name', self::RETIRED)
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table($rolePivot)->whereIn('permission_id', $ids)->delete();
            DB::table($userPivot)->whereIn('permission_id', $ids)->delete();
            DB::table($permissionTable)->whereIn('id', $ids)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Re-create empty permissions only; grants/historical data are not restored.
        $permissionTable = config('permission.table_names.permissions', 'permissions');

        foreach (self::RETIRED as $name) {
            DB::table($permissionTable)->insertOrIgnore([
                'name' => $name,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
