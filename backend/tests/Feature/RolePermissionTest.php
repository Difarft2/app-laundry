<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user->fresh();
    }

    public function test_only_karyawan_can_create_orders(): void
    {
        $this->assertTrue(
            $this->userWithRole('karyawan')->hasPermissionTo('orders.create')
        );

        foreach (['owner', 'admin', 'kurir'] as $role) {
            $this->assertFalse(
                $this->userWithRole($role)->hasPermissionTo('orders.create'),
                "Role {$role} tidak boleh memiliki orders.create."
            );
        }
    }

    public function test_admin_has_agreed_v1_matrix_without_order_fulfillment_rights(): void
    {
        $admin = $this->userWithRole('admin');

        $readPermissions = [
            'dashboard.view',
            'users.view',
            'services.view',
            'service-times.view',
            'payment-methods.view',
            'orders.view',
            'payments.view',
            'laundry.view',
            'delivery.view',
            'reports.view',
        ];

        foreach ($readPermissions as $permission) {
            $this->assertTrue(
                $admin->hasPermissionTo($permission),
                "Admin harus memiliki {$permission}."
            );
        }

        // Owner decision: the V1 seeder deliberately grants Admin user,
        // service, service-time and payment-method management. The test
        // follows the seeder matrix instead of the old read-only assumption.
        $managementPermissions = [
            'users.create',
            'users.update',
            'users.delete',
            'services.create',
            'services.update',
            'services.delete',
            'service-times.create',
            'service-times.update',
            'service-times.delete',
            'payment-methods.create',
            'payment-methods.update',
            'payment-methods.delete',
            'finance.view',
            'finance.manage',
        ];

        foreach ($managementPermissions as $permission) {
            $this->assertTrue(
                $admin->hasPermissionTo($permission),
                "Admin harus memiliki {$permission}."
            );
        }

        $writePermissions = [
            'orders.create',
            'orders.update',
            'orders.delete',
            'orders.update-status',
            'payments.create',
            'laundry.update',
            'delivery.assign',
            'delivery.update',
            'delivery.verify',
            'users.approve',
        ];

        foreach ($writePermissions as $permission) {
            $this->assertFalse(
                $admin->hasPermissionTo($permission),
                "Admin tidak boleh memiliki {$permission}."
            );
        }

        // Admin mengelola pengaturan global dan hak akses.
        $this->assertTrue($admin->hasPermissionTo('settings.manage'));
        $this->assertTrue($admin->hasPermissionTo('roles.manage'));
    }

    public function test_owner_cannot_create_orders_or_manage_master_data(): void
    {
        $owner = $this->userWithRole('owner');

        $forbiddenPermissions = [
            'orders.create',
            'services.create',
            'services.update',
            'services.delete',
            'service-times.create',
            'service-times.update',
            'service-times.delete',
            'payment-methods.create',
            'payment-methods.update',
            'payment-methods.delete',
            'settings.manage',
            'roles.manage',
        ];

        foreach ($forbiddenPermissions as $permission) {
            $this->assertFalse(
                $owner->hasPermissionTo($permission),
                "Owner tidak boleh memiliki {$permission}."
            );
        }

        $allowedPermissions = [
            'dashboard.view',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'orders.view',
            'orders.update-status',
            'payments.view',
            'delivery.view',
            'delivery.assign',
            'reports.view',
        ];

        foreach ($allowedPermissions as $permission) {
            $this->assertTrue(
                $owner->hasPermissionTo($permission),
                "Owner harus memiliki {$permission}."
            );
        }
    }

    public function test_karyawan_can_create_orders_and_manage_master_data(): void
    {
        $karyawan = $this->userWithRole('karyawan');

        $allowedPermissions = [
            'orders.create',
            'orders.view',
            'orders.update',
            'orders.update-status',
            'services.create',
            'service-times.create',
            'payment-methods.create',
            'payments.create',
            'laundry.update',
        ];

        foreach ($allowedPermissions as $permission) {
            $this->assertTrue(
                $karyawan->hasPermissionTo($permission),
                "Karyawan harus memiliki {$permission}."
            );
        }

        $this->assertFalse($karyawan->hasPermissionTo('reports.view'));
        $this->assertFalse($karyawan->hasPermissionTo('users.view'));
        $this->assertFalse($karyawan->hasPermissionTo('settings.manage'));
        $this->assertFalse($karyawan->hasPermissionTo('roles.manage'));
    }

    public function test_kurir_only_has_delivery_access(): void
    {
        $kurir = $this->userWithRole('kurir');

        $this->assertTrue($kurir->hasPermissionTo('dashboard.view'));
        $this->assertTrue($kurir->hasPermissionTo('delivery.view'));
        $this->assertTrue($kurir->hasPermissionTo('delivery.update'));

        $forbiddenPermissions = [
            'orders.view',
            'orders.create',
            'orders.update',
            'payments.view',
            'payments.create',
            'services.view',
            'service-times.view',
            'payment-methods.view',
            'laundry.view',
            'users.view',
            'reports.view',
            'delivery.assign',
            'settings.manage',
            'roles.manage',
        ];

        foreach ($forbiddenPermissions as $permission) {
            $this->assertFalse(
                $kurir->hasPermissionTo($permission),
                "Kurir tidak boleh memiliki {$permission}."
            );
        }
    }

    public function test_permission_seeder_is_idempotent_and_preserves_each_role_access(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $permissionCount = Permission::count();
        $roleCount = Role::count();
        $this->seed(RolePermissionSeeder::class);

        $this->assertSame($permissionCount, Permission::count());
        $this->assertSame($roleCount, Role::count());

        $admin = $this->userWithRole('admin');
        $owner = $this->userWithRole('owner');
        $karyawan = $this->userWithRole('karyawan');
        $kurir = $this->userWithRole('kurir');

        $this->assertFalse($admin->hasPermissionTo('delivery.verify'));
        $this->assertTrue($karyawan->hasPermissionTo('service-times.create'));
        $this->assertTrue($owner->hasPermissionTo('delivery.verify'));
        $this->assertTrue($kurir->hasPermissionTo('delivery.update'));
    }

    public function test_repeated_seeding_keeps_existing_bi_role_permissions(): void
    {
        $biGrants = [
            'owner' => ['bi.refunds.approve', 'bi.void.manage', 'bi.export'],
            'admin' => ['bi.export', 'bi.void.manage'],
            'karyawan' => ['bi.orders.manage'],
            'kurir' => ['bi.logistics.update'],
        ];

        foreach (array_merge(...array_values($biGrants)) as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        foreach ($biGrants as $roleName => $permissions) {
            Role::findByName($roleName, 'web')->givePermissionTo($permissions);
        }

        $permissionCount = Permission::count();
        $roleCount = Role::count();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->assertSame($permissionCount, Permission::count());
        $this->assertSame($roleCount, Role::count());

        foreach ($biGrants as $roleName => $permissions) {
            $role = Role::findByName($roleName, 'web');

            foreach ($permissions as $permission) {
                $this->assertTrue(
                    $role->hasPermissionTo($permission),
                    "Role {$roleName} harus tetap memiliki {$permission} setelah seeding."
                );
            }
        }

        $this->assertTrue($this->userWithRole('admin')->hasPermissionTo('users.create'));
        $this->assertTrue($this->userWithRole('karyawan')->hasPermissionTo('orders.create'));
        $this->assertTrue($this->userWithRole('kurir')->hasPermissionTo('delivery.update'));
    }

    public function test_admin_and_owner_are_forbidden_from_creating_orders_via_api(): void
    {
        foreach (['admin', 'owner'] as $role) {
            $response = $this->actingAs($this->userWithRole($role), 'sanctum')
                ->postJson('/api/v1/orders', []);

            $response->assertForbidden();
        }
    }

    public function test_bi_permissions_cannot_be_managed_or_listed_through_v1_endpoints(): void
    {
        $admin = $this->userWithRole('admin');
        $karyawan = $this->userWithRole('karyawan');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/role-permission/karyawan', [
                'permissions' => [
                    ['name' => 'bi.refunds.approve', 'status' => 'GRANT'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('permissions.0.name');
        $this->assertFalse($karyawan->fresh()->hasPermissionTo('bi.refunds.approve'));

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/user-permission/'.$karyawan->id, [
                'permission_name' => 'bi.export',
                'status' => 'GRANT',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('permission_name');
        $this->assertDatabaseMissing('user_permission_overrides', [
            'user_id' => $karyawan->id,
            'permission_name' => 'bi.export',
        ]);

        $rolePermissions = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/role-permission/karyawan')
            ->assertOk()
            ->json('permissions');
        $this->assertArrayHasKey('orders.create', $rolePermissions);
        $this->assertSame([], $this->biPermissionKeys($rolePermissions));

        $userPermissions = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/user-permission/'.$karyawan->id)
            ->assertOk()
            ->json('permissions');
        $this->assertArrayHasKey('orders.view', $userPermissions);
        $this->assertSame([], $this->biPermissionKeys($userPermissions));
    }

    public function test_non_admin_roles_cannot_grant_bi_permissions_through_v1_endpoints(): void
    {
        $target = $this->userWithRole('karyawan');

        foreach (['karyawan', 'kurir', 'owner'] as $role) {
            $actor = $this->userWithRole($role);

            $this->actingAs($actor, 'sanctum')
                ->getJson('/api/v1/role-permission/karyawan')
                ->assertForbidden();

            $this->actingAs($actor, 'sanctum')
                ->putJson('/api/v1/role-permission/karyawan', [
                    'permissions' => [
                        ['name' => 'bi.refunds.approve', 'status' => 'GRANT'],
                    ],
                ])
                ->assertForbidden();

            $this->actingAs($actor, 'sanctum')
                ->getJson('/api/v1/user-permission/'.$target->id)
                ->assertForbidden();

            $this->actingAs($actor, 'sanctum')
                ->putJson('/api/v1/user-permission/'.$target->id, [
                    'permission_name' => 'bi.refunds.approve',
                    'status' => 'GRANT',
                ])
                ->assertForbidden();
        }

        $this->assertFalse($target->fresh()->hasPermissionTo('bi.refunds.approve'));
        $this->assertDatabaseMissing('user_permission_overrides', [
            'permission_name' => 'bi.refunds.approve',
        ]);
    }

    /**
     * @param  array<string, mixed>  $permissions
     * @return list<string>
     */
    private function biPermissionKeys(array $permissions): array
    {
        return array_values(array_filter(
            array_keys($permissions),
            static fn ($name): bool => is_string($name) && str_starts_with($name, 'bi.')
        ));
    }
}
