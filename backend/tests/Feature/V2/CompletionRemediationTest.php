<?php

namespace Tests\Feature\V2;

use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\V2\Customer;
use App\Models\V2\CustomerMappingReview;
use App\Models\V2\PaymentAttemptEvent;
use App\Services\V2\Customer\CustomerService;
use Tests\V2TestCase;

final class CompletionRemediationTest extends V2TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
    }

    public function test_v2_validation_not_found_and_timestamps_follow_contract_envelope(): void
    {
        $owner = $this->userWithRole('owner');

        $validation = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v2/payments', [])
            ->assertStatus(422);

        $validation->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'errors']);

        $missing = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/orders/999999')
            ->assertNotFound();

        $missing->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'errors']);

        $karyawan = $this->userWithRole('karyawan');
        $forbidden = $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v2/audit')
            ->assertForbidden();

        $forbidden->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'errors']);

        $kpi = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi/F-04?period=monthly')
            ->assertOk();

        $this->assertStringEndsWith('Z', (string) $kpi->json('data.period.start'));
        $this->assertStringEndsWith('Z', (string) $kpi->json('data.period.end'));
    }

    public function test_unauthenticated_v2_request_uses_contract_error_envelope(): void
    {
        $response = $this->getJson('/api/v2/kpi')->assertUnauthorized();

        $response->assertJsonPath('success', false)
            ->assertJsonPath('errors.auth.0', 'Autentikasi diperlukan.')
            ->assertJsonStructure(['success', 'message', 'errors']);
    }

    public function test_manual_expiry_cannot_happen_before_the_one_hour_window(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 30000, 'jumlah' => 1]]);

        $paymentId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 30000,
            'amount_received' => 30000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $this->setClock('2026-11-29 08:30:00');
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$paymentId}/expire")
            ->assertStatus(409);

        $this->assertSame('menunggu', Pembayaran::findOrFail($paymentId)->status_pembayaran);

        $this->setClock('2026-11-29 09:01:00');
        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$paymentId}/expire")
            ->assertOk()
            ->assertJsonPath('data.status_pembayaran', 'kedaluwarsa');
    }

    public function test_only_dedicated_retry_emits_retried_event_with_parent_attempt_id(): void
    {
        $this->setClock('2026-11-29 08:00:00');
        $owner = $this->userWithRole('owner');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $qris = MetodePembayaran::where('kode', 'qris')->firstOrFail();

        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);

        $dpId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 40000,
            'amount_received' => 40000,
            'jenis_pembayaran' => 'dp',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $pelunasanId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $cash->id_metode_pembayaran,
            'jumlah_bayar' => 60000,
            'amount_received' => 60000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $this->assertSame(0, PaymentAttemptEvent::whereIn('id_pembayaran', [$dpId, $pelunasanId])
            ->where('action', 'retried')
            ->count());

        $expiredOrder = $this->orderWithLines([['harga' => 50000, 'jumlah' => 1]]);
        $expiredId = $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments', [
            'id_pesanan' => $expiredOrder->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'jumlah_bayar' => 50000,
            'amount_received' => 50000,
            'jenis_pembayaran' => 'pelunasan',
            'idempotency_key' => $this->uuid(),
        ])->assertCreated()->json('data.id_pembayaran');

        $this->setClock('2026-11-29 09:01:00');
        $this->actingAs($owner, 'sanctum')->postJson('/api/v2/payments/expire-due')->assertOk();

        $retryId = $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v2/payments/{$expiredId}/retry", [
                'id_metode_pembayaran' => $qris->id_metode_pembayaran,
                'jumlah_bayar' => 50000,
                'amount_received' => 50000,
                'jenis_pembayaran' => 'pelunasan',
                'idempotency_key' => $this->uuid(),
            ])
            ->assertCreated()
            ->json('data.id_pembayaran');

        $event = PaymentAttemptEvent::where('id_pembayaran', $retryId)
            ->where('action', 'retried')
            ->firstOrFail();

        $this->assertSame((int) $expiredId, (int) $event->metadata['parent_attempt_id']);
    }

    public function test_order_region_chain_and_client_retry_parent_are_rejected(): void
    {
        $owner = $this->userWithRole('owner');
        $layanan = \App\Models\Layanan::query()->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v2/orders', [
                'nama_pelanggan' => 'Pelanggan Wilayah',
                'no_hp' => '081234567890',
                'provinsi_code' => '31',
                'kota_kabupaten_code' => '31.01',
                'kecamatan_code' => '99.99.99',
                'detail_pesanan' => [
                    ['id_layanan' => $layanan->id_layanan, 'jumlah' => 1],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['region']);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v2/orders', [
                'nama_pelanggan' => 'Pelanggan Retry',
                'no_hp' => '081234567890',
                'detail_pesanan' => [
                    ['id_layanan' => $layanan->id_layanan, 'jumlah' => 1],
                ],
                'pembayaran' => [
                    'id_metode_pembayaran' => MetodePembayaran::where('kode', 'tunai')->firstOrFail()->id_metode_pembayaran,
                    'jumlah_bayar' => 10000,
                    'idempotency_key' => $this->uuid(),
                    'parent_attempt_id' => 1,
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pembayaran.parent_attempt_id']);
    }

    public function test_ambiguous_customer_lookups_reuse_one_open_mapping_review(): void
    {
        $owner = $this->userWithRole('owner');

        Customer::factory()->create([
            'nama_customer' => 'Nama Lama',
            'no_hp' => '081999999999',
            'status_validasi' => 'aktif',
        ]);

        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]]);
        $payload = [
            'nama_pelanggan' => 'Nama Baru',
            'no_hp' => '081999999999',
        ];

        $service = app(CustomerService::class);
        $first = $service->resolveOrCreateForOrder($payload, $order, $owner);
        $second = $service->resolveOrCreateForOrder($payload, $order, $owner);

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertSame(1, CustomerMappingReview::where('status', 'perlu_ditinjau')
            ->where('no_hp', '081999999999')
            ->where('id_pesanan', $order->id_pesanan)
            ->count());
    }

    public function test_void_register_resolves_actor_name_without_per_row_lookups(): void
    {
        $owner = $this->userWithRole('owner');
        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
            'void_at' => now(),
            'void_by' => $owner->id,
            'void_reason' => 'Uji audit void',
        ]);

        $response = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/audit/void?period=monthly')
            ->assertOk();

        $row = collect($response->json('data.items'))
            ->firstWhere('entity_type', 'pesanan');

        $this->assertNotNull($row);
        $this->assertSame($owner->name, $row['void']['void_by_name']);
        $this->assertSame($order->id_pesanan, $row['entity_id']);
    }
}
