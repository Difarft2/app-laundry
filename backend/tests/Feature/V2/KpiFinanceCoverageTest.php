<?php

namespace Tests\Feature\V2;

use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Pengeluaran;
use App\Models\Pesanan;
use Tests\V2TestCase;

final class KpiFinanceCoverageTest extends V2TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
    }

    public function test_f07_splits_amount_applied_by_payment_method(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();
        $cash = MetodePembayaran::where('kode', 'tunai')->firstOrFail();
        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]]);

        $this->paymentAt($order, $transfer, 60000, '2026-11-05 09:00:00');
        $this->paymentAt($order, $cash, 40000, '2026-11-06 09:00:00', 45000);

        $metric = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-07')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-07.code', 'F-07')
            ->assertJsonPath('data.metrics.F-07.value', 100000)
            ->assertJsonPath('data.metrics.F-07.extra.breakdown.transfer_bank', 60000)
            ->assertJsonPath('data.metrics.F-07.extra.breakdown.tunai', 40000)
            ->json('data.metrics.F-07');

        // amount_applied, bukan jumlah_bayar / amount_received, yang menjadi dasar.
        $this->assertMoney(100000, (float) $metric['value']);
        $this->assertMoney(100000, (float) ($metric['extra']['breakdown']['transfer_bank']
            + $metric['extra']['breakdown']['tunai']));
    }

    public function test_f09_f10_ignore_pending_and_cancelled_order_payments(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();

        $paid = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]]);
        $this->paymentAt($paid, $transfer, 100000, '2026-11-04 09:00:00');

        $partial = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]]);
        $this->paymentAt($partial, $transfer, 40000, '2026-11-05 09:00:00');

        $unpaid = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]]);
        Pembayaran::factory()->create([
            'id_pesanan' => $unpaid->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'kode_metode' => 'transfer_bank',
            'status_pembayaran' => 'menunggu',
            'tanggal_pembayaran' => '2026-11-06 09:00:00',
            'jumlah_bayar' => 100000,
            'amount_received' => 100000,
            'amount_applied' => 0,
            'expires_at' => '2026-11-20 10:30:00',
        ]);

        $cancelled = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]], [
            'status_pesanan' => 'dibatalkan',
        ]);
        $this->paymentAt($cancelled, $transfer, 100000, '2026-11-07 09:00:00');

        $metrics = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-09&only[]=F-10')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-09.value', 160000)
            ->assertJsonPath('data.metrics.F-09.extra.orders', 3)
            ->assertJsonPath('data.metrics.F-10.value', 2)
            ->json('data.metrics');

        $this->assertMoney(160000, (float) $metrics['F-09']['value']);
        $this->assertSame(2, (int) $metrics['F-10']['value']);
    }

    public function test_f15_f16_f17_use_net_order_value_paid_orders_and_paid_refunds(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $owner = $this->userWithRole('owner');
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();

        $first = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]]);
        $second = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]], ['diskon' => 0]);
        $this->paymentAt($first, $transfer, 60000, '2026-11-05 09:00:00');
        $this->paymentAt($first, $transfer, 40000, '2026-11-06 09:00:00');
        $this->paidRefund($first, 20000)->update(['paid_at' => '2026-11-10 09:00:00']);

        $metrics = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-03&only[]=F-04&only[]=F-11&only[]=F-15&only[]=F-16&only[]=F-17')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-03.value', 200000)
            ->assertJsonPath('data.metrics.F-04.value', 100000)
            ->assertJsonPath('data.metrics.F-11.value', 20000)
            ->assertJsonPath('data.metrics.F-15.value', 50)
            ->assertJsonPath('data.metrics.F-16.value', 100000)
            ->assertJsonPath('data.metrics.F-17.value', 20)
            ->json('data.metrics');

        $this->assertSame(200000.0, (float) $metrics['F-15']['denominator']);
        $this->assertSame(100000.0, (float) $metrics['F-16']['numerator']);
        $this->assertSame(1.0, (float) $metrics['F-16']['denominator']);
        $this->assertSame(100000.0, (float) $metrics['F-17']['denominator']);
        $this->assertNotNull($second);
    }

    public function test_f21_counts_only_irrecoverable_costs_of_cancelled_sources(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $owner = $this->userWithRole('owner');

        $cancelled = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 1]], [
            'status_pesanan' => 'dibatalkan',
        ]);
        $active = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 1]]);

        $irrecoverable = Pengeluaran::factory()->create([
            'jumlah' => 15000,
            'tanggal' => '2026-11-08',
            'status_pengeluaran' => 'berlaku',
            'source_type' => 'pesanan',
            'source_id' => $cancelled->id_pesanan,
            'tidak_dapat_dikembalikan' => true,
        ]);
        Pengeluaran::factory()->create([
            'jumlah' => 10000,
            'tanggal' => '2026-11-09',
            'status_pengeluaran' => 'berlaku',
            'source_type' => 'pesanan',
            'source_id' => $active->id_pesanan,
            'tidak_dapat_dikembalikan' => true,
        ]);
        Pengeluaran::factory()->create([
            'jumlah' => 5000,
            'tanggal' => '2026-11-10',
            'status_pengeluaran' => 'berlaku',
            'source_type' => 'pesanan',
            'source_id' => $cancelled->id_pesanan,
            'tidak_dapat_dikembalikan' => false,
        ]);
        Pengeluaran::factory()->create([
            'jumlah' => 7000,
            'tanggal' => '2026-11-11',
            'status_pengeluaran' => 'dibatalkan',
            'source_type' => 'pesanan',
            'source_id' => $cancelled->id_pesanan,
            'tidak_dapat_dikembalikan' => true,
        ]);

        $this->assertTrue((bool) $irrecoverable->tidak_dapat_dikembalikan);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-13&only[]=F-21')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-13.value', 30000)
            ->assertJsonPath('data.metrics.F-21.value', 15000);
    }

    private function isolatedOrder(array $lines, array $overrides = []): Pesanan
    {
        $order = $this->orderWithLines($lines, $overrides);
        $order->pembayaran()->delete();

        return $order;
    }

    private function paymentAt(
        Pesanan $order,
        MetodePembayaran $method,
        float $applied,
        string $at,
        ?float $received = null,
    ): Pembayaran {
        $payment = $this->successfulPayment($order, $applied, $method, $received);
        $payment->update(['tanggal_pembayaran' => $at]);

        return $payment->refresh();
    }
}
