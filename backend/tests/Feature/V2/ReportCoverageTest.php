<?php

namespace Tests\Feature\V2;

use App\Models\AntarJemput;
use App\Models\Layanan;
use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Pengeluaran;
use App\Models\Pesanan;
use App\Models\User;
use Tests\V2TestCase;

final class ReportCoverageTest extends V2TestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMasterData();
        $this->owner = $this->userWithRole('owner');
        $this->setClock('2026-11-20 10:00:00');
    }

    public function test_rpt02_order_values_match_the_filtered_order_rows(): void
    {
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();

        $finished = $this->orderWithLines([['harga' => 10000, 'jumlah' => 10]], [
            'status_pesanan' => 'selesai',
            'tanggal_masuk' => '2026-11-02 08:00:00',
        ]);
        $active = $this->orderWithLines([['harga' => 10000, 'jumlah' => 5]], [
            'status_pesanan' => 'diproses',
            'tanggal_masuk' => '2026-11-03 08:00:00',
        ]);
        $this->paymentAt($finished, $transfer, 60000, '2026-11-05 09:00:00');

        $report = $this->getReport('/api/v2/reports/RPT-02?period=monthly&status=selesai');

        $this->assertSame('RPT-02', $report['metadata']['report_id']);
        $this->assertCount(1, $report['details']);
        $this->assertSame($finished->id_pesanan, $report['details'][0]['id_pesanan']);
        $this->assertMoney(100000, $report['details'][0]['nilai_bruto']);
        $this->assertMoney(100000, $report['details'][0]['nilai_neto']);
        $this->assertMoney(60000, $report['details'][0]['pembayaran_diterima']);
        $this->assertMoney(40000, $report['details'][0]['sisa_tagihan']);
        $this->assertSame('belum_lunas', $report['details'][0]['status_lunas']);

        $this->assertMoney(1, $report['summary']['jumlah_pesanan']['value']);
        $this->assertMoney(100000, $report['summary']['nilai_bruto']['value']);
        $this->assertMoney(100000, $report['summary']['nilai_neto']['value']);
        $this->assertMoney(60000, $report['summary']['pembayaran_diterima']['value']);
        $this->assertMoney(40000, $report['summary']['sisa_tagihan']['value']);
        $this->assertSame(0, (int) $report['summary']['lunas']['value']);
        $this->assertSame(1, (int) $report['summary']['belum_lunas']['value']);
        $this->assertNotSame($active->id_pesanan, $finished->id_pesanan);
    }

    public function test_rpt03_receivables_and_settlement_counts_use_the_same_rows(): void
    {
        $transfer = MetodePembayaran::where('kode', 'transfer_bank')->firstOrFail();

        $settled = $this->orderWithLines([['harga' => 10000, 'jumlah' => 10]], ['tanggal_masuk' => '2026-11-02 08:00:00']);
        $partial = $this->orderWithLines([['harga' => 10000, 'jumlah' => 10]], ['tanggal_masuk' => '2026-11-03 08:00:00']);
        $this->paymentAt($settled, $transfer, 100000, '2026-11-04 09:00:00');
        Pembayaran::factory()->create([
            'id_pesanan' => $partial->id_pesanan,
            'id_metode_pembayaran' => $transfer->id_metode_pembayaran,
            'kode_metode' => 'transfer_bank',
            'status_pembayaran' => 'menunggu',
            'tanggal_pembayaran' => '2026-11-05 09:00:00',
            'jumlah_bayar' => 60000,
            'amount_received' => 60000,
            'amount_applied' => 0,
            'expires_at' => '2026-11-20 10:30:00',
        ]);
        $this->paymentAt($partial, $transfer, 40000, '2026-11-06 09:00:00');

        $all = $this->getReport('/api/v2/reports/RPT-03?period=monthly');
        $this->assertCount(2, $all['details']);
        $this->assertMoney(60000, $all['summary']['total_piutang']['value']);
        $this->assertSame(1, (int) $all['summary']['jumlah_pesanan_belum_lunas']['value']);
        $this->assertSame(1, (int) $all['summary']['jumlah_pesanan_lunas']['value']);

        $unsettled = $this->getReport('/api/v2/reports/RPT-03?period=monthly&status=belum_lunas');
        $this->assertCount(1, $unsettled['details']);
        $this->assertMoney(60000, $unsettled['summary']['total_piutang']['value']);
        $this->assertSame(1, (int) $unsettled['summary']['jumlah_pesanan_belum_lunas']['value']);

        $paid = $this->getReport('/api/v2/reports/RPT-03?period=monthly&status=lunas');
        $this->assertCount(1, $paid['details']);
        $this->assertMoney(0, $paid['summary']['total_piutang']['value']);
    }

    public function test_rpt04_and_rpt14_separate_valid_cancelled_and_irrecoverable_costs(): void
    {
        $cancelledOrder = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
            'status_pesanan' => 'dibatalkan',
            'tanggal_masuk' => '2026-11-02 08:00:00',
        ]);

        Pengeluaran::factory()->create([
            'jumlah' => 15000,
            'tanggal' => '2026-11-08',
            'status_pengeluaran' => 'berlaku',
            'is_automatic' => false,
            'source_type' => 'pesanan',
            'source_id' => $cancelledOrder->id_pesanan,
            'tidak_dapat_dikembalikan' => true,
        ]);
        Pengeluaran::factory()->create([
            'jumlah' => 10000,
            'tanggal' => '2026-11-09',
            'status_pengeluaran' => 'berlaku',
            'is_automatic' => true,
            'source_type' => 'antar_jemput',
            'source_id' => 999,
        ]);
        Pengeluaran::factory()->create([
            'jumlah' => 7000,
            'tanggal' => '2026-11-10',
            'status_pengeluaran' => 'dibatalkan',
            'is_automatic' => false,
            'source_type' => 'pesanan',
            'source_id' => $cancelledOrder->id_pesanan,
            'tidak_dapat_dikembalikan' => true,
        ]);

        $rpt04 = $this->getReport('/api/v2/reports/RPT-04?period=monthly');
        $this->assertCount(3, $rpt04['details']);
        $this->assertMoney(25000, $rpt04['summary']['total_pengeluaran']['value']);
        $this->assertMoney(25000, $rpt04['summary']['berlaku']['value']);
        $this->assertMoney(7000, $rpt04['summary']['dibatalkan']['value']);
        $this->assertMoney(10000, $rpt04['summary']['otomatis']['value']);
        $this->assertMoney(22000, $rpt04['summary']['manual']['value']);
        $this->assertMoney(15000, $rpt04['summary']['biaya_aktual_transaksi_batal']['value']);

        $rpt14 = $this->getReport('/api/v2/reports/RPT-14?period=monthly&status_pengeluaran=berlaku&sumber=pesanan');
        $this->assertCount(1, $rpt14['details']);
        $this->assertTrue((bool) $rpt14['details'][0]['transaksi_sumber_batal']);
        $this->assertMoney(15000, $rpt14['summary']['total_pengeluaran']['value']);
        $this->assertMoney(15000, $rpt14['summary']['biaya_aktual_transaksi_batal']['value']);
    }

    public function test_rpt05_discount_allocation_reconciles_to_the_order_discount(): void
    {
        $layanan = Layanan::factory()->create(['harga' => 100]);
        $created = $this->actingAs($this->owner, 'sanctum')->postJson('/api/v2/orders', [
            'nama_pelanggan' => 'Pelanggan Diskon',
            'no_hp' => '081111111111',
            'tanggal_masuk' => '2026-11-04 09:00:00',
            'tipe_diskon' => 'nominal',
            'nilai_diskon' => 30,
            'detail_pesanan' => [
                ['id_layanan' => $layanan->id_layanan, 'jumlah' => 1, 'satuan' => 'kg'],
                ['id_layanan' => $layanan->id_layanan, 'jumlah' => 2, 'satuan' => 'kg'],
            ],
        ])->assertCreated()->json('data');

        $this->assertMoney(300, $created['subtotal']);
        $this->assertMoney(30, $created['diskon']);
        $this->assertMoney(270, $created['total_harga']);

        $report = $this->getReport('/api/v2/reports/RPT-05?period=monthly&jenis=nominal');
        $this->assertCount(1, $report['details']);
        $this->assertMoney(30, $report['summary']['total_diskon']['value']);
        $this->assertMoney(30, $report['summary']['diskon_nominal']['value']);
        $this->assertMoney(0, $report['summary']['diskon_persen']['value']);
        $this->assertMoney(300, $report['summary']['nilai_sebelum']['value']);
        $this->assertMoney(270, $report['summary']['nilai_sesudah']['value']);
        $this->assertMoney(0, $report['summary']['selisih_alokasi']['value']);

        $allocated = array_sum(array_column($report['details'][0]['alokasi_per_baris'], 'alokasi_diskon'));
        $this->assertMoney(30, $allocated);
    }

    public function test_rpt07_keeps_service_units_separate(): void
    {
        $this->orderWithLines([
            ['harga' => 10000, 'jumlah' => 2, 'satuan' => 'kg'],
            ['harga' => 10000, 'jumlah' => 3, 'satuan' => 'pcs'],
        ], ['tanggal_masuk' => '2026-11-04 09:00:00']);

        $all = $this->getReport('/api/v2/reports/RPT-07?period=monthly');
        $this->assertCount(2, $all['details']);
        $this->assertSame(1, (int) $all['summary']['jumlah_pesanan']['value']);
        $this->assertSame(2, (int) $all['summary']['jumlah_baris']['value']);
        $this->assertMoney(5, $all['summary']['total_kuantitas']['value']);
        $this->assertSame('Detail laporan', $all['summary']['total_kuantitas']['source']);
        $this->assertMoney(50000, $all['summary']['nilai_bruto']['value']);

        $kg = $this->getReport('/api/v2/reports/RPT-07?period=monthly&satuan=kg');
        $this->assertCount(1, $kg['details']);
        $this->assertSame('kg', $kg['details'][0]['satuan']);
        $this->assertSame(1, (int) $kg['summary']['jumlah_baris']['value']);
        $this->assertMoney(2, $kg['summary']['total_kuantitas']['value']);
        $this->assertMoney(20000, $kg['summary']['nilai_bruto']['value']);
        $this->assertMoney(20000, $kg['summary']['nilai_neto']['value']);
    }

    public function test_rpt09_logistics_summary_matches_filtered_tasks_and_expense_cost(): void
    {
        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 1]], [
            'tanggal_masuk' => '2026-11-02 08:00:00',
        ]);
        $courier = $this->userWithRole('kurir');

        $pickup = AntarJemput::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'id_kurir' => $courier->id,
            'jenis_antar_jemput' => 'penjemputan',
            'status_antar_jemput' => 'selesai',
            'jadwal' => '2026-11-05 09:00:00',
            'tanggal_selesai' => '2026-11-05 10:00:00',
            'verified_at' => '2026-11-05 09:30:00',
            'kecamatan_code' => '31.01.01',
        ]);
        AntarJemput::factory()->create([
            'id_pesanan' => null,
            'jenis_antar_jemput' => 'penjemputan',
            'status_antar_jemput' => 'selesai',
            'jadwal' => '2026-11-06 09:00:00',
            'tanggal_selesai' => '2026-11-06 10:00:00',
            'verified_at' => '2026-11-06 09:30:00',
            'kecamatan_code' => '31.01.01',
        ]);
        AntarJemput::factory()->create([
            'id_pesanan' => null,
            'jenis_antar_jemput' => 'pengantaran',
            'status_antar_jemput' => 'selesai',
            'jadwal' => '2026-11-07 11:00:00',
            'tanggal_selesai' => '2026-11-07 12:00:00',
            'kecamatan_code' => '31.01.01',
        ]);
        Pengeluaran::factory()->create([
            'jumlah' => 5000,
            'tanggal' => '2026-11-05',
            'status_pengeluaran' => 'berlaku',
            'is_automatic' => true,
            'source_type' => 'antar_jemput',
            'source_id' => $pickup->id_antar_jemput,
        ]);

        $report = $this->getReport('/api/v2/reports/RPT-09?period=monthly&jenis=penjemputan&wilayah=31.01.01');
        $this->assertCount(2, $report['details']);
        $this->assertSame(2, (int) $report['summary']['pickup']['value']);
        $this->assertSame(0, (int) $report['summary']['pengantaran']['value']);
        $this->assertMoney(60, $report['summary']['rata_rata_durasi_pickup']['value']);
        $this->assertSame(0.5, (float) $report['summary']['konversi_pickup']['value']);
        $this->assertMoney(5000, $report['summary']['biaya_logistik']['value']);

        foreach ($report['details'] as $detail) {
            $this->assertSame('penjemputan', $detail['jenis']);
            $this->assertSame('31.01.01', $detail['wilayah']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getReport(string $uri): array
    {
        return $this->actingAs($this->owner, 'sanctum')
            ->getJson($uri)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('data');
    }

    private function paymentAt(
        Pesanan $order,
        MetodePembayaran $method,
        float $applied,
        string $at,
    ): Pembayaran {
        $payment = $this->successfulPayment($order, $applied, $method);
        $payment->update(['tanggal_pembayaran' => $at]);

        return $payment->refresh();
    }
}
