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

        // Karyawan must be allowed
        $this->actingAs($this->karyawan, 'sanctum')
            ->patchJson('/api/v1/orders/'.$order->id_pesanan.'/status', [
                'status_pesanan' => 'selesai',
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
     * V1 Delivery Status: PATCH /{deliveryTask}/status
     * Owner/Admin: 403 (enforced in controller), Karyawan+Kurir: allowed
     */
    public function test_v1_delivery_status_rbac(): void
    {
        $task = $logistics = new \App\Services\V2\Logistics\LogisticsService(); $logistics->createTask($this->taskPayload('landing', [
            'landing_reference' => 'LR-2026-001',
            'jenis_antar_jemput' => 'penjemputan',
        ]), $this->owner);

        // Owner must not update status
        $this->actingAs($this->owner, 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'ditugaskan',
            ])
            ->assertForbidden();

        // Admin must not update status
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'ditugaskan',
            ])
            ->assertForbidden();

        // Karyawan must be allowed
        $this->actingAs($this->karyawan, 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'ditugaskan',
            ])
            ->assertOk();

        // Kurir must be allowed (for their own tasks)
        $this->actingAs($this->kurir, 'sanctum')
            ->patchJson('/api/v1/delivery-tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'ditugaskan',
            ])
            ->assertOk();
    }

    /**
     * V2 Laundry Status
     * Owner/Admin: 403 (check bi.delivery.update-status), Karyawan: allowed, Kurir: has bi.delivery.update-status
     */
    public function test_v2_laundry_status_rbac(): void
    {
        $task = $logistics = new \App\Services\V2\Logistics\LogisticsService(); $logistics->createTask($this->taskPayload('landing', [
            'landing_reference' => 'LR-2026-002',
            'jenis_antar_jemput' => 'penjemputan',
        ]), $this->owner);

        // Owner must not update status
        $this->actingAs($this->owner, 'sanctum')
            ->patchJson('/api/v2/tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'selesai',
            ])
            ->assertForbidden();

        // Admin must not update status
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/v2/tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'selesai',
            ])
            ->assertForbidden();

        // Karyawan must be allowed (has bi.delivery.update-status)
        $this->actingAs($this->karyawan, 'sanctum')
            ->patchJson('/api/v2/tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'selesai',
            ])
            ->assertOk();

        // Kurir must be allowed (has bi.delivery.update-status in seeder)
        $this->actingAs($this->kurir, 'sanctum')
            ->patchJson('/api/v2/tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'selesai',
            ])
            ->assertOk();
    }

    /**
     * V2 Delivery Status
     * Owner/Admin: 403, Karyawan+Kurir: allowed (have bi.delivery.update-status)
     */
    public function test_v2_delivery_status_rbac(): void
    {
        $task = $logistics = new \App\Services\V2\Logistics\LogisticsService(); $logistics->createTask($this->taskPayload('landing', [
            'landing_reference' => 'LR-2026-003',
            'jenis_antar_jemput' => 'pengantaran',
        ]), $this->owner);

        // Owner must not update status
        $this->actingAs($this->owner, 'sanctum')
            ->patchJson('/api/v2/tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'selesai',
            ])
            ->assertForbidden();

        // Admin must not update status
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/v2/tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'selesai',
            ])
            ->assertForbidden();

        // Karyawan must be allowed
        $this->actingAs($this->karyawan, 'sanctum')
            ->patchJson('/api/v2/tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'selesai',
            ])
            ->assertOk();

        // Kurir must be allowed (has bi.delivery.update-status in seeder)
        $this->actingAs($this->kurir, 'sanctum')
            ->patchJson('/api/v2/tasks/'.$task->id_antar_jemput.'/status', [
                'status_antar_jemput' => 'selesai',
            ])
            ->assertOk();
    }

    /**
     * Create Delivery Task: POST /api/v1/orders/{order}/delivery
     * Owner/Admin/Karyawan/Kurir should all be allowed (uses delivery.assign)
     */
    public function test_create_delivery_task_rbac(): void
    {
        $order = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]], [
            'no_hp' => '083000000001',
        ]);

        // Owner must be allowed (uses delivery.assign)
        $response = $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v1/orders/'.$order->id_pesanan.'/delivery', []);
        $response->assertOk();

        // Admin must be allowed
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/orders/'.$order->id_pesanan.'/delivery', []);
        $response->assertOk();

        // Karyawan must be allowed
        $response = $this->actingAs($this->karyawan, 'sanctum')
            ->postJson('/api/v1/orders/'.$order->id_pesanan.'/delivery', []);
        $response->assertOk();

        // Kurir must be allowed
        $response = $this->actingAs($this->kurir, 'sanctum')
            ->postJson('/api/v1/orders/'.$order->id_pesanan.'/delivery', []);
        $response->assertOk();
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
