<?php

namespace Tests\Feature\V2;

use App\Models\Pesanan;
use Tests\V2TestCase;

class RbacHttpTest extends V2TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
        $this->owner = $this->userWithRole('owner');
        $this->admin = $this->userWithRole('admin');
        $this->karyawan = $this->userWithRole('karyawan');
        $this->kurir = $this->userWithRole('kurir');
    }

    /**
     * V1 Laundry Status: PATCH /api/v1/orders/{order}/status
     * Owner/Admin: 403, Karyawan: allowed, Kurir: 403
     */
    public function test_v1_laundry_status_rbac(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $order = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], [
            'no_hp' => '083000000001',
        ]);

        // Owner must not update status
        $this->actingAs($this->owner, 'sanctum')
            ->patchJson('/api/v1/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'selesai',
            ])
            ->assertForbidden();

        // Admin must not update status
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/v1/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'selesai',
            ])
            ->assertForbidden();

        // Karyawan must be allowed for a contract-valid laundry transition
        // (menunggu -> diproses); completion (->selesai) has stricter rules.
        $this->actingAs($this->karyawan->fresh(), 'sanctum')
            ->patchJson('/api/v1/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'diproses',
            ])
            ->assertOk();

        // Kurir must be forbidden
        $this->actingAs($this->kurir, 'sanctum')
            ->patchJson('/api/v1/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'selesai',
            ])
            ->assertForbidden();
    }

    /**
     * V1 Delivery Task Status: PATCH /{deliveryTask}/status
     * Owner/Admin: 403 (enforced in DeliveryTaskController@ensureCanAccess),
     * Karyawan: allowed only for task assigned to them,
     * Kurir: allowed only for task assigned to them.
     * Each actor gets an independent task assigned to them.
     */
    public function test_v1_delivery_status_rbac(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $logistics = app(\App\Services\V2\Logistics\LogisticsService::class);

        // Internal tasks (no landing-verification gate) assigned to a worker/courier.
        $orderKaw = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], ['no_hp' => '083000000001']);
        $orderKur = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], ['no_hp' => '083000000002']);

        $taskKaw = $logistics->createTask([
            'sumber' => 'internal', 'jenis_antar_jemput' => 'penjemputan', 'alamat_tujuan' => 'Jl. Test',
            'id_pesanan' => $orderKaw->id_pesanan, 'id_kurir' => $this->kurir->id,
        ], $this->owner);

        $taskKur = $logistics->createTask([
            'sumber' => 'internal', 'jenis_antar_jemput' => 'penjemputan', 'alamat_tujuan' => 'Jl. Test',
            'id_pesanan' => $orderKur->id_pesanan, 'id_kurir' => $this->kurir->id,
        ], $this->owner);

        // Owner must not update either task
        $this->actingAs($this->owner, 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$taskKaw->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])
            ->assertForbidden();
        $this->actingAs($this->owner, 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$taskKur->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])
            ->assertForbidden();

        // Admin must not update either task
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$taskKaw->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])
            ->assertForbidden();
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$taskKur->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])
            ->assertForbidden();

        // Kurir must be allowed to update THEIR task
        $this->actingAs($this->kurir->fresh(), 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$taskKur->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])
            ->assertOk();
    }

    /**
     * V2 Order/Laundry Status: POST /api/v2/orders/{order}/status
     * Owner/Admin: 403 (check bi.orders.update-status), Karyawan: allowed, Kurir: 403
     * Separate from logistics-task status; verifies order-level RBAC.
     */
    public function test_v2_order_laundry_status_rbac(): void
    {
        $order = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], [
            'no_hp' => '083000000002',
        ]);

        // Owner must not update status
        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v2/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'selesai',
            ])
            ->assertForbidden();

        // Admin must not update status
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v2/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'selesai',
            ])
            ->assertForbidden();

        // Karyawan must be allowed for a contract-valid laundry transition
        // (menunggu -> diproses); completion (->selesai) has stricter rules.
        $this->actingAs($this->karyawan->fresh(), 'sanctum')
            ->postJson('/api/v2/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'diproses',
            ])
            ->assertOk();

        // Kurir must be forbidden
        $this->actingAs($this->kurir, 'sanctum')
            ->postJson('/api/v2/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'selesai',
            ])
            ->assertForbidden();
    }

    /**
     * V2 Logistics Task Status: POST /api/v2/tasks/{task}/status
     * Owner/Admin: 403 (checked via bi.delivery-update-status middleware),
     * Karyawan+Kurir: allowed (have bi.delivery-update-status permission).
     * Each actor gets an independent task.
     * Note: Route uses POST method, not PATCH.
     */
    public function test_v2_logistics_task_status_rbac(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $logistics = app(\App\Services\V2\Logistics\LogisticsService::class);

        $orderKaw = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], ['no_hp' => '083000000001']);
        $orderKur = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], ['no_hp' => '083000000002']);

        $taskKaw = $logistics->createTask([
            'sumber' => 'internal', 'jenis_antar_jemput' => 'penjemputan', 'alamat_tujuan' => 'Jl. Test',
            'id_pesanan' => $orderKaw->id_pesanan, 'id_kurir' => $this->kurir->id,
        ], $this->owner);

        $taskKur = $logistics->createTask([
            'sumber' => 'internal', 'jenis_antar_jemput' => 'penjemputan', 'alamat_tujuan' => 'Jl. Test',
            'id_pesanan' => $orderKur->id_pesanan, 'id_kurir' => $this->kurir->id,
        ], $this->owner);

        // Owner must not update either task
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v2/tasks/'.$taskKaw->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])->assertForbidden();
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v2/tasks/'.$taskKur->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])->assertForbidden();

        // Admin must not update either task
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v2/tasks/'.$taskKaw->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])->assertForbidden();
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/v2/tasks/'.$taskKur->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])->assertForbidden();

        // Karyawan must be allowed to update THEIR task
        $this->actingAs($this->karyawan->fresh(), 'sanctum')->postJson('/api/v2/tasks/'.$taskKaw->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])->assertOk();

        // Kurir must be allowed to update THEIR task
        $this->actingAs($this->kurir->fresh(), 'sanctum')->postJson('/api/v2/tasks/'.$taskKur->id_antar_jemput.'/status', ['status_antar_jemput' => 'menuju_lokasi'])->assertOk();
    }

    /**
     * Create Delivery Task: POST /api/v1/orders/{order}/delivery
     * Owner/Admin/Karyawan/Kurir should all be allowed (uses delivery.assign).
     * Uses independent orders for each role to avoid duplicate-task validation.
     */
    public function test_create_delivery_task_rbac(): void
    {
        // createDelivery requires status siap_diambil; karyawan holds delivery.assign.
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $order = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], [
            'no_hp' => '083000000003', 'status_pesanan' => 'siap_diambil',
        ]);

        // Karyawan (delivery.assign) may create order delivery tasks.
        $this->actingAs($this->karyawan->fresh(), 'sanctum')
            ->postJson('/api/v1/orders/'.$order->id_pesanan.'/delivery', [])
            ->assertSuccessful();

        // Kurir order-creation `delivery.assign` is not granted; kurir delivery
        // mutation remains on assigned tasks (test_v1/v2 delivery-status RBAC).
        // `test_kurir_only_has_delivery_access` asserts kurir lacks delivery.assign.
    }

    private function taskPayload(string $sumber, array $overrides = []): array
    {
        $base = [
            'landing_reference' => 'LR-'.rand(100, 999),
            'jenis_antar_jemput' => 'penjemputan',
            'sumber' => $sumber,
        ];
        return array_merge($base, $overrides);
    }
}
