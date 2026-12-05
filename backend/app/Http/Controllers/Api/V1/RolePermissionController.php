<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Permission\UpdateRolePermissionRequest;
use App\Http\Requests\Api\V1\Permission\UserPermissionOverrideRequest;
use App\Models\User;
use App\Support\AdminManageablePermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionController extends Controller
{
    public function index(Request $request)
    {
        // Only Admin can access
        abort_unless($request->user()->hasRole('admin'), 403);

        $roleName = $request->route('role') ?? $request->query('role');

        abort_unless(in_array($roleName, AdminManageablePermissions::MANAGEABLE_ROLES, true), 404);

        $role = Role::findByName($roleName, 'web');
        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', AdminManageablePermissions::ALL)
            ->get();

        $rolePermissions = [];
        foreach ($permissions as $permission) {
            $rolePermissions[$permission->name] = [
                'name' => $permission->name,
                'granted' => $role->hasPermissionTo($permission),
            ];
        }

        return response()->json([
            'success' => true,
            'role' => $roleName,
            'permissions' => $rolePermissions,
        ]);
    }

    public function update(UpdateRolePermissionRequest $request, string $roleName)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        // Admin may only manage Karyawan/Kurir roles, never Owner/Admin.
        abort_unless(in_array($roleName, AdminManageablePermissions::MANAGEABLE_ROLES, true), 404);

        $role = Role::findByName($roleName, 'web');

        $validated = $request->validated();
        $permissionsToUpdate = $validated['permissions'] ?? [];

        DB::transaction(function () use ($role, $permissionsToUpdate) {
            foreach ($permissionsToUpdate as $permission) {
                $permName = $permission['name'];
                $status = $permission['status'];

                $this->assertV1PermissionName($permName);
                $this->assertAdminManageable($permName);
                $this->assertNotSensitiveEscalation($permName);

                if ($status === 'GRANT') {
                    $role->givePermissionTo($permName);
                } elseif ($status === 'REVOKE' || $status === 'DENY') {
                    $role->revokePermissionTo($permName);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            'success' => true,
            'message' => 'Permission role berhasil diupdate.',
            'role' => $roleName,
        ]);
    }

    /**
     * @param  int  $userId
     */
    public function updateUser(UserPermissionOverrideRequest $request, $userId)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $user = User::findOrFail($userId);

        // Admin cannot edit own permissions.
        if ($user->id === $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat mengubah permission akun sendiri.',
            ], 403);
        }

        // Admin cannot edit permissions of Owner/Admin.
        if ($user->hasRole('owner') || $user->hasRole('admin')) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat mengubah permission akun Admin atau Owner.',
            ], 403);
        }

        // Only Karyawan/Kurir can be targeted.
        abort_unless($user->hasAnyRole(AdminManageablePermissions::MANAGEABLE_ROLES), 403, 'Target hanya boleh Karyawan atau Kurir.');

        $validated = $request->validated();
        $permissionName = $validated['permission_name'];
        $status = $validated['status']; // GRANT, DENY, or INHERIT

        $this->assertV1PermissionName($permissionName);
        $this->assertAdminManageable($permissionName);
        $this->assertNotSensitiveEscalation($permissionName);

        DB::transaction(function () use ($user, $permissionName, $status) {
            if ($status === 'INHERIT') {
                // Remove any override, so user inherits from role
                DB::table('user_permission_overrides')
                    ->where('user_id', $user->id)
                    ->where('permission_name', $permissionName)
                    ->delete();
            } elseif ($status === 'GRANT') {
                DB::table('user_permission_overrides')
                    ->upsert(
                        [
                            [
                                'user_id' => $user->id,
                                'permission_name' => $permissionName,
                                'status' => 'GRANT',
                            ]
                        ],
                        ['user_id', 'permission_name'],
                        ['status' => 'GRANT']
                    );
            } elseif ($status === 'DENY') {
                DB::table('user_permission_overrides')
                    ->upsert(
                        [
                            [
                                'user_id' => $user->id,
                                'permission_name' => $permissionName,
                                'status' => 'DENY',
                            ]
                        ],
                        ['user_id', 'permission_name'],
                        ['status' => 'DENY']
                    );
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            'success' => true,
            'message' => 'Permission akun berhasil diupdate.',
            'user' => $user->name,
            'permission' => $permissionName,
            'status' => $status,
        ]);
    }

    /**
     * @param  int  $userId
     */
    public function showUserOverrides(Request $request, $userId)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $user = User::findOrFail($userId);

        // Admin cannot view permissions for self, other Admin, or Owner.
        if ($user->id === $request->user()->id || $user->hasRole('admin') || $user->hasRole('owner')) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Admin atau Owner tidak dapat dikelola.',
            ], 403);
        }

        // Only Karyawan/Kurir can be targeted.
        abort_unless($user->hasAnyRole(AdminManageablePermissions::MANAGEABLE_ROLES), 403, 'Target hanya boleh Karyawan atau Kurir.');

        // Get user's role-based permissions
        $overrides = DB::table('user_permission_overrides')
            ->where('user_id', $userId)
            ->pluck('status', 'permission_name');

        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->whereIn('name', AdminManageablePermissions::ALL)
            ->get()
            ->mapWithKeys(function ($permission) use ($user, $overrides) {
                $status = $overrides->get($permission->name) ?? 'INHERIT';

                return [
                    $permission->name => [
                        'name' => $permission->name,
                        'status' => $status,
                        'granted' => $user->hasPermissionTo($permission->name),
                    ]
                ];
            });

        return response()->json([
            'success' => true,
            'user' => $userId,
            'permissions' => $permissions,
        ]);
    }

    /**
     * BI permissions are managed by the V2 contract, never through the V1
     * role/user permission endpoints. The retired `bi.*` domain is excluded.
     */
    private function assertV1PermissionName(string $permissionName): void
    {
        abort_unless(
            ! str_starts_with($permissionName, 'bi.'),
            403,
            'Permission BI tidak dapat dikelola melalui API V1.'
        );
    }

    /**
     * Admin may only manage a strict allowlist for Karyawan/Kurir.
     */
    private function assertAdminManageable(string $permissionName): void
    {
        abort_unless(
            AdminManageablePermissions::allows($permissionName),
            403,
            'Permission ini tidak dapat dikelola Admin.'
        );
    }

    /**
     * Extra guardrail against privilege escalation to sensitive permissions.
     */
    private function assertNotSensitiveEscalation(string $permissionName): void
    {
        abort_unless(
            ! in_array($permissionName, AdminManageablePermissions::SENSITIVE_DENYLIST, true),
            403,
            'Permission sensitif tidak dapat dikelola melalui endpoint ini.'
        );
    }
}
