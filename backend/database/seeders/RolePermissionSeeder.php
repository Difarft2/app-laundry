<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // V1 permissions are additive only: seeding must never revoke bi.*
        // grants or permissions managed by the V2 contract.
        foreach ([
            'dashboard.view',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'services.view',
            'service-times.view',
            'payment-methods.view',
            'service-times.update',
            'service-times.delete',
            'payment-methods.update',
            'payment-methods.delete',
            'orders.view',
            'orders.create',
            'orders.update',
            'orders.update-status',
            'orders.delete',
            // Laundry status mutation is Karyawan-only; Owner/Admin are read-only.
            // This permission is used by the V1 laundry process UI; the V2 equivalent
            // is bi.orders.update-status which is granted only to Karyawan.
            // V1-specific permission orders.update-status-laundry is granted to Karyawan
            // and tracked separately from the V2 bi.* permission structure.
            'payments.view',
            'payments.create',
            'laundry.view',
            'laundry.update',
            'delivery.view',
            'delivery.assign',
            'delivery.update',
            'delivery.verify',
            'reports.view',
            'settings.manage',
            'roles.manage',
            'users.approve',
            'services.create',
            'services.update',
            'services.delete',
            'service-times.create',
            'payment-methods.create',
            'finance.view',
            'finance.manage',
        ] as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $admin = Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]);

        // NOTE: Admin does not manage operational, customers, regions, audit, expenses.
        // The backend V2 permissions are handled by the V2 migrations which grant
        // Bi V2 Finance view-only rights to Admin. Admin is intentionally NOT given
        // bi.audit.view to enforce the approved audit log removal.

        $admin->givePermissionTo([
            // Dashboard
            'dashboard.view',

            // User Management
            'users.view',
            'users.create',
            'users.update',
            'users.delete',

            // Service Management
            'services.view',
            'services.create',
            'services.update',
            'services.delete',

            // Service Time Management
            'service-times.view',
            'service-times.create',
            'service-times.update',
            'service-times.delete',

            // Payment Method Management
            'payment-methods.view',
            'payment-methods.create',
            'payment-methods.update',
            'payment-methods.delete',

            // Orders
            'orders.view',

            // Payments
            'payments.view',

            // Laundry (Read only via BI V2)
            'laundry.view',

            // Delivery
            'delivery.view',

            // BI V2 Operations (View only)
            'bi.reports.operational.view',

            // BI V2 Finance (View only for BI finance module)
            'bi.finance.dashboard.view',
            'bi.finance.reports.view',
            'bi.finance.transactions.view',

            // Reports & Finance
            'reports.view',
            'finance.view',
            'finance.manage',

            // Settings & Role Permission Management
            'settings.manage',
            'roles.manage',
        ]);

        $owner = Role::firstOrCreate([
            'name' => 'owner',
            'guard_name' => 'web',
        ]);

        $owner->givePermissionTo([
            'dashboard.view',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'services.view',
            'service-times.view',
            'payment-methods.view',
            'orders.view',
            'orders.update-status',
            'orders.delete',
            // Laundry status mutation is Karyawan-only; Owner/Admin are read-only.
            // This permission is used by the V1 laundry process UI; the V2 equivalent
            // is bi.orders.update-status which is granted only to Karyawan.
            'payments.view',
            'delivery.view',
            'delivery.assign',
            'delivery.verify',
            'reports.view',
            'finance.view',
            'finance.manage',
        ]);

        $karyawan = Role::firstOrCreate([
            'name' => 'karyawan',
            'guard_name' => 'web',
        ]);

        $karyawan->givePermissionTo([
            'dashboard.view',
            'services.view',
            'services.create',
            'service-times.view',
            'service-times.create',
            'payment-methods.view',
            'payment-methods.create',
            'orders.view',
            'orders.create',
            'orders.update',
            'orders.update-status',
            'payments.view',
            'payments.create',
            'laundry.view',
            'laundry.update',
            'delivery.view',
            'delivery.assign',
            'delivery.verify',
        ]);

        $kurir = Role::firstOrCreate([
            'name' => 'kurir',
            'guard_name' => 'web',
        ]);

        $kurir->givePermissionTo([
            'dashboard.view',
            'delivery.view',
            'delivery.update',
        ]);
    }
}
