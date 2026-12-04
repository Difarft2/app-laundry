<?php

namespace Tests\Feature\V2;

use App\Models\MetodePembayaran;
use App\Models\V2\Refund;
use App\Services\OrderQrCode;
use Database\Seeders\RolePermissionSeeder;
use Tests\V2TestCase;

/**
 * Regression tests for refund request by Nomor Nota:
 * - order lookup and refund use kode_pesanan, not the internal id_pesanan
 * - QR nota payload is the Nomor Nota
 * - metode must be 'tunai' only
 * - required fields enforced by backend
 */
final class RefundRequestValidationTest extends V2TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
        // Nomor Nota lookup uses the V1 orders.view permission which is only
        // created by the role/permission seeder (the V2 migration only seeds
        // bi.* permissions). Seeding keeps the test aligned with production.
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_order_lookup_by_nomor_nota_succeeds(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);

        $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v1/orders/lookup?kode_pesanan='.$order->kode_pesanan)
            ->assertOk()
            ->assertJsonPath('data.kode_pesanan', $order->kode_pesanan)
            ->assertJsonPath('data.id_pesanan', $order->id_pesanan)
            ->assertJsonPath('data.pelanggan.nama', $order->nama_pelanggan);
    }

    public function test_order_lookup_with_unknown_nomor_nota_is_rejected(): void
    {
        $karyawan = $this->userWithRole('karyawan');

        $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v1/orders/lookup?kode_pesanan=ORD-20990101-TIDAKADA')
            ->assertNotFound();
    }

    public function test_refund_by_nomor_nota_links_to_correct_internal_order_id(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);
        $this->successfulPayment($order, 100000, $cash);

        $response = $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 50000,
            'metode' => 'tunai',
            'alasan' => 'Refund sebagian karena pembatalan',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.kode_pesanan', $order->kode_pesanan)
            ->assertJsonPath('data.id_pesanan', $order->id_pesanan)
            ->assertJsonPath('data.metode', 'tunai')
            ->assertJsonPath('data.status', 'diajukan');

        $refund = Refund::findOrFail($response->json('data.id_refund'));
        $this->assertSame($order->id_pesanan, $refund->id_pesanan);
        $this->assertSame('tunai', $refund->metode);
    }

    public function test_refund_without_nomor_nota_is_rejected(): void
    {
        $karyawan = $this->userWithRole('karyawan');

        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'jenis_refund' => 'pembayaran',
            'nominal' => 50000,
            'metode' => 'tunai',
            'alasan' => 'Tanpa nomor nota',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['kode_pesanan']);

        $this->assertSame(0, Refund::query()->count());
    }

    public function test_refund_with_unknown_nomor_nota_is_rejected(): void
    {
        $karyawan = $this->userWithRole('karyawan');

        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => 'ORD-20990101-TIDAKADA',
            'jenis_refund' => 'pembayaran',
            'nominal' => 50000,
            'metode' => 'tunai',
            'alasan' => 'Nomor nota tidak ada',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['kode_pesanan']);

        $this->assertSame(0, Refund::query()->count());
    }

    public function test_refund_payload_does_not_require_internal_id(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 75000, 'jumlah' => 1]]);
        $this->successfulPayment($order, 75000, $cash);

        // Only Nomor Nota is sent; id_pesanan must not be required.
        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => strtolower($order->kode_pesanan),
            'jenis_refund' => 'pembayaran',
            'nominal' => 10000,
            'metode' => 'tunai',
            'alasan' => 'Huruf kecil harus dinormalisasi',
        ])->assertCreated();
    }

    public function test_non_tunai_method_is_rejected_by_endpoint(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);
        $this->successfulPayment($order, 100000, $cash);

        foreach (['transfer_bank', 'qris', 'transfer', 'whatever'] as $metode) {
            $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
                'kode_pesanan' => $order->kode_pesanan,
                'jenis_refund' => 'pembayaran',
                'nominal' => 50000,
                'metode' => $metode,
                'alasan' => 'Metode selain tunai harus ditolak',
            ])->assertStatus(422)
                ->assertJsonValidationErrors(['metode']);
        }

        $this->assertSame(0, Refund::query()->count());
    }

    public function test_missing_alasan_is_rejected(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);
        $this->successfulPayment($order, 100000, $cash);

        $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
            'kode_pesanan' => $order->kode_pesanan,
            'jenis_refund' => 'pembayaran',
            'nominal' => 50000,
            'metode' => 'tunai',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['alasan']);
    }

    public function test_invalid_nominal_is_rejected(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->orderWithLines([['harga' => 100000, 'jumlah' => 1]]);
        $this->successfulPayment($order, 100000, $cash);

        foreach ([0, -1] as $nominal) {
            $this->actingAs($karyawan, 'sanctum')->postJson('/api/v2/refunds', [
                'kode_pesanan' => $order->kode_pesanan,
                'jenis_refund' => 'pembayaran',
                'nominal' => $nominal,
                'metode' => 'tunai',
                'alasan' => 'Nominal tidak valid',
            ])->assertStatus(422)
                ->assertJsonValidationErrors(['nominal']);
        }
    }

    public function test_order_qr_payload_contains_nomor_nota(): void
    {
        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]]);

        $payload = OrderQrCode::payloadFor($order);

        $this->assertSame($order->kode_pesanan, $payload);
        $this->assertNotSame((string) $order->id_pesanan, $payload);
        // QR must carry the human-readable Nomor Nota, never a bare internal id.
        $this->assertMatchesRegularExpression('/^[A-Z]{2,}-[A-Z0-9-]+$/', $payload);
    }

    public function test_qr_payload_and_manual_input_resolve_same_order(): void
    {
        $karyawan = $this->userWithRole('karyawan');
        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]]);
        $qrPayload = OrderQrCode::payloadFor($order);

        $manual = $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v1/orders/lookup?kode_pesanan='.$order->kode_pesanan)
            ->assertOk();

        // Simulate a QR reader returning the raw payload.
        $scanned = $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v1/orders/lookup?kode_pesanan='.$qrPayload)
            ->assertOk();

        $this->assertSame(
            $manual->json('data.id_pesanan'),
            $scanned->json('data.id_pesanan')
        );
    }

    public function test_invalid_qr_payload_is_not_resolved_to_an_order(): void
    {
        $karyawan = $this->userWithRole('karyawan');

        // A QR payload that does not contain a Nomor Nota must not silently
        // match any order. The scanner rejects it before lookup, and the
        // lookup endpoint also returns 404 for unknown values.
        $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v1/orders/lookup?kode_pesanan=BUKAN-QR-NOTA')
            ->assertNotFound();
    }
}
