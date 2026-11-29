<?php

namespace Tests\Feature\V2;

use App\Models\AntarJemput;
use App\Models\MetodePembayaran;
use App\Models\Pembayaran;
use App\Models\Pengeluaran;
use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\Customer;
use App\Models\V2\Refund;
use App\Services\V2\Kpi\KpiService;
use App\Services\V2\Report\ReportKpiBridge;
use Tests\V2TestCase;
use ZipArchive;

final class KpiReportTest extends V2TestCase
{
    public function test_dp_and_pelunasan_kpis_use_amount_applied_and_display_only_received(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([
            ['harga' => 10000, 'jumlah' => 40],
        ], [
            'status_pesanan' => 'selesai',
            'tanggal_masuk' => '2026-11-02 08:00:00',
            'tanggal_selesai' => '2026-11-10 08:00:00',
        ]);

        $dp = $this->paymentAt($order, $master['transfer'], 100000, '2026-11-05 09:00:00', 100000, 'dp');
        $lunas = $this->paymentAt($order, $master['cash'], 400000, '2026-11-12 09:00:00', 450000);

        $this->assertSame(2, $order->pembayaran()->count());
        $this->assertMoney(500000, $order->pembayaran()->sum('amount_applied'));
        $this->assertSame('dp', $dp->jenis_pembayaran);
        $this->assertSame('pelunasan', $lunas->jenis_pembayaran);
        $this->assertSame($order->id_pesanan, $lunas->id_pesanan);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-01&only[]=F-02&only[]=F-03&only[]=F-04&only[]=F-05&only[]=F-06&only[]=F-08&only[]=F-09&only[]=O-01&only[]=O-02')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.metrics.F-01.value', 400000)
            ->assertJsonPath('data.metrics.F-02.value', 0)
            ->assertJsonPath('data.metrics.F-03.value', 400000)
            ->assertJsonPath('data.metrics.F-04.value', 500000)
            ->assertJsonPath('data.metrics.F-05.value', 550000)
            ->assertJsonPath('data.metrics.F-06.value', 50000)
            ->assertJsonPath('data.metrics.F-08.value', 0)
            ->assertJsonPath('data.metrics.F-09.value', 0)
            ->assertJsonPath('data.metrics.O-01.value', 1)
            ->assertJsonPath('data.metrics.O-02.value', 1);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-01?period=monthly')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.dp.value', 100000)
            ->assertJsonPath('data.summary.pelunasan.value', 400000)
            ->assertJsonPath('data.summary.penerimaan_bruto.value', 500000)
            ->assertJsonCount(2, 'data.details');
    }

    public function test_on_time_late_and_void_orders_are_classified_correctly(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $onTime = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 3]], [
            'status_pesanan' => 'selesai',
            'tanggal_masuk' => '2026-11-01 08:00:00',
            'estimasi_selesai' => '2026-11-05 08:00:00',
            'tanggal_selesai' => '2026-11-04 08:00:00',
        ]);
        $late = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 4]], [
            'status_pesanan' => 'selesai',
            'tanggal_masuk' => '2026-11-02 08:00:00',
            'estimasi_selesai' => '2026-11-05 08:00:00',
            'tanggal_selesai' => '2026-11-06 08:00:00',
        ]);
        $unassessable = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 2]], [
            'status_pesanan' => 'selesai',
            'tanggal_masuk' => '2026-11-03 08:00:00',
            'estimasi_selesai' => null,
            'tanggal_selesai' => null,
        ]);
        $void = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 9]], [
            'status_pesanan' => 'selesai',
            'tanggal_masuk' => '2026-11-04 08:00:00',
            'estimasi_selesai' => '2026-11-06 08:00:00',
            'tanggal_selesai' => '2026-11-05 08:00:00',
        ]);
        $void->update([
            'void_at' => '2026-11-15 10:00:00',
            'void_by' => $owner->id,
            'void_reason' => 'Duplikat input',
        ]);

        $this->assertSame(1, Pesanan::whereNotNull('void_at')->count());
        $this->assertSame(3, Pesanan::whereNull('void_at')->where('status_pesanan', 'selesai')->count());
        $this->assertNull($unassessable->tanggal_selesai);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=O-01&only[]=O-02&only[]=O-08&only[]=O-10')
            ->assertOk()
            ->assertJsonPath('data.metrics.O-01.value', 3)
            ->assertJsonPath('data.metrics.O-02.value', 2)
            ->assertJsonPath('data.metrics.O-08.value', 1)
            ->assertJsonPath('data.metrics.O-08.extra.assessable', 2)
            ->assertJsonPath('data.metrics.O-10.value', 1);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-10?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.summary.pesanan_masuk.value', 3)
            ->assertJsonPath('data.summary.pesanan_selesai.value', 2)
            ->assertJsonPath('data.summary.tepat_waktu.value', 1)
            ->assertJsonPath('data.summary.tingkat_tepat_waktu.value', 0.5)
            ->assertJsonPath('data.summary.tidak_dapat_dinilai.value', 1);

        $this->assertNotSame($void->id_pesanan, $late->id_pesanan);
        $this->assertTrue($onTime->tanggal_selesai->lessThanOrEqualTo($onTime->estimasi_selesai));
        $this->assertTrue($late->tanggal_selesai->greaterThan($late->estimasi_selesai));
    }

    public function test_voided_rows_are_excluded_from_kpi_and_kept_in_separate_void_register(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 20]]);
        $activePayment = $this->paymentAt($order, $master['cash'], 100000, '2026-11-05 09:00:00');
        $voidPayment = $this->paymentAt($order, $master['transfer'], 500000, '2026-11-06 09:00:00');
        $voidPayment->update([
            'void_at' => '2026-11-15 11:00:00',
            'void_by' => $owner->id,
            'void_reason' => 'Pembayaran duplikat',
        ]);

        $activeExpense = $this->validExpense(20000, '2026-11-07');
        $voidExpense = $this->validExpense(300000, '2026-11-08');
        $voidExpense->update([
            'void_at' => '2026-11-16 11:00:00',
            'void_by' => $owner->id,
            'void_reason' => 'Biaya tidak terbukti',
        ]);

        $activeRefund = $this->paidRefund($order, 10000);
        $voidRefund = $this->paidRefund($order, 75000);
        $voidRefund->update([
            'void_at' => '2026-11-17 11:00:00',
            'void_by' => $owner->id,
            'void_reason' => 'Refund dibatalkan',
        ]);

        $this->assertSame('berhasil', $activePayment->status_pembayaran);
        $this->assertSame(1, Pembayaran::whereNotNull('void_at')->count());
        $this->assertSame(1, Pengeluaran::whereNotNull('void_at')->count());
        $this->assertSame(1, Refund::whereNotNull('void_at')->count());
        $this->assertMoney(20000, (float) $activeExpense->jumlah);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-04&only[]=F-11&only[]=F-13')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-04.value', 100000)
            ->assertJsonPath('data.metrics.F-11.value', 10000)
            ->assertJsonPath('data.metrics.F-13.value', 20000);

        $voidAudit = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/audit/void?period=monthly&per_page=100')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pagination.total', 3)
            ->json('data.items');

        $byType = [];
        foreach ($voidAudit as $item) {
            $byType[$item['entity_type']] = $item;
        }

        $entityTypes = array_keys($byType);
        sort($entityTypes);
        $this->assertSame(['pembayaran', 'pengeluaran', 'refund'], $entityTypes);
        $this->assertMoney(500000, $byType['pembayaran']['original_amount']);
        $this->assertMoney(300000, $byType['pengeluaran']['original_amount']);
        $this->assertMoney(75000, $byType['refund']['original_amount']);
        foreach ($byType as $item) {
            $this->assertSame($owner->id, $item['void']['void_by']);
            $this->assertSame('Owner User', $item['void']['void_by_name']);
            $this->assertNotNull($item['void']['void_at']);
            $this->assertNotSame('', $item['void']['void_reason']);
        }

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-12?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.summary.total_data_void.value', 3)
            ->assertJsonPath('data.summary.total_nilai_asal.value', 875000)
            ->assertJsonCount(3, 'data.details');
    }

    public function test_refunds_use_paid_at_include_expired_funds_and_allow_negative_f12(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]]);
        $this->paymentAt($order, $master['cash'], 100000, '2026-11-05 09:00:00');

        $expiredFunds = $this->paidRefund($order, 120000, 'expired_funds');
        $expiredFunds->update(['paid_at' => '2026-11-10 12:00:00']);

        $laterRefund = $this->paidRefund($order, 50000);
        $laterRefund->update(['paid_at' => '2026-12-05 12:00:00']);

        $this->assertSame('2026-11-10 12:00:00', $expiredFunds->fresh()->paid_at->toDateTimeString());
        $this->assertSame('2026-12-05 12:00:00', $laterRefund->fresh()->paid_at->toDateTimeString());

        $kpi = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-04&only[]=F-11&only[]=F-12&only[]=R-02')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-04.value', 100000)
            ->assertJsonPath('data.metrics.F-11.value', 120000)
            ->assertJsonPath('data.metrics.F-11.extra.expired_funds', 120000)
            ->assertJsonPath('data.metrics.F-12.value', -20000)
            ->assertJsonPath('data.metrics.F-12.extra.gross_receipt', 100000)
            ->assertJsonPath('data.metrics.F-12.extra.refund', 120000)
            ->assertJsonPath('data.metrics.R-02.value', 120000)
            ->json('data.metrics');

        $this->assertSame(-20000.0, (float) $kpi['F-12']['value']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=custom&from=2026-12-01&to=2026-12-31&only[]=R-02&only[]=F-11')
            ->assertOk()
            ->assertJsonPath('data.metrics.R-02.value', 50000)
            ->assertJsonPath('data.metrics.F-11.value', 50000);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-06?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.summary.total_refund.value', 120000)
            ->assertJsonPath('data.summary.refund_expired_funds.value', 120000)
            ->assertJsonCount(1, 'data.details');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-11?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.summary.refund.value', 120000)
            ->assertJsonPath('data.summary.pendapatan_aktual.value', -20000);
    }

    public function test_pending_expired_and_retry_attempts_use_jumlah_bayar_as_display_only(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 40]]);

        $pending = Pembayaran::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $master['transfer']->id_metode_pembayaran,
            'kode_metode' => 'transfer_bank',
            'status_pembayaran' => 'menunggu',
            'tanggal_pembayaran' => '2026-11-20 09:00:00',
            'amount_applied' => 0,
            'amount_received' => 150000,
            'jumlah_bayar' => 150000,
            'expires_at' => '2026-11-20 10:30:00',
        ]);
        $retry = Pembayaran::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'parent_attempt_id' => $pending->id_pembayaran,
            'id_metode_pembayaran' => $master['transfer']->id_metode_pembayaran,
            'kode_metode' => 'transfer_bank',
            'status_pembayaran' => 'menunggu',
            'tanggal_pembayaran' => '2026-11-20 09:30:00',
            'amount_applied' => 0,
            'amount_received' => 90000,
            'jumlah_bayar' => 90000,
            'expires_at' => '2026-11-20 10:45:00',
        ]);
        $expired = Pembayaran::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $master['qris']->id_metode_pembayaran,
            'kode_metode' => 'qris',
            'status_pembayaran' => 'kedaluwarsa',
            'tanggal_pembayaran' => '2026-11-20 08:00:00',
            'amount_applied' => 0,
            'amount_received' => 80000,
            'jumlah_bayar' => 80000,
            'expires_at' => '2026-11-20 09:50:00',
            'expired_at' => '2026-11-20 09:55:00',
        ]);

        $this->assertSame($pending->id_pembayaran, $retry->parent_attempt_id);
        $this->assertSame('menunggu', $pending->fresh()->status_pembayaran);
        $this->assertSame('kedaluwarsa', $expired->fresh()->status_pembayaran);

        $metrics = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-04&only[]=F-08&only[]=F-18&only[]=F-19&only[]=F-20')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-04.value', 0)
            ->assertJsonPath('data.metrics.F-08.value', 240000)
            ->assertJsonPath('data.metrics.F-08.extra.count', 2)
            ->assertJsonPath('data.metrics.F-08.extra.display_only_basis', 'jumlah_bayar')
            ->assertJsonPath('data.metrics.F-18.value', 80000)
            ->assertJsonPath('data.metrics.F-18.extra.display_only_basis', 'jumlah_bayar')
            ->assertJsonPath('data.metrics.F-19.value', 0)
            ->assertJsonPath('data.metrics.F-20.value', 1)
            ->assertJsonPath('data.metrics.F-20.extra.orders_with_retry', 1)
            ->json('data.metrics');

        $this->assertSame(240000.0, (float) $metrics['F-08']['value']);
        $this->assertSame(80000.0, (float) $metrics['F-18']['value']);
    }

    public function test_report_drilldown_summary_is_the_aggregate_of_the_same_details(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 30]]);
        $this->paymentAt($order, $master['cash'], 300000, '2026-11-08 09:00:00');
        $refund = $this->paidRefund($order, 25000);
        $refund->update(['paid_at' => '2026-11-09 09:00:00']);

        $report = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-01?period=monthly')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.metadata.report_id', 'RPT-01')
            ->assertJsonPath('data.drilldown.url', '/api/v2/reports/RPT-01/drilldown')
            ->json('data');

        $drilldown = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-01/drilldown?period=monthly')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('data');

        $this->assertSame($report['summary'], $drilldown['summary']);
        $this->assertSame($report['details'], $drilldown['details']);

        $gross = 0.0;
        $refunded = 0.0;
        foreach ($report['details'] as $detail) {
            $gross += (float) $detail['amount_applied'];
            $refunded += (float) $detail['nominal_refund'];
        }

        $this->assertMoney(300000, $gross);
        $this->assertMoney(25000, $refunded);
        $this->assertMoney($gross, $report['summary']['penerimaan_bruto']['value']);
        $this->assertMoney($refunded, $report['summary']['refund']['value']);
        $this->assertMoney($gross - $refunded, $report['summary']['penerimaan_neto']['value']);
        $this->assertSame('KPI F-04', $report['summary']['penerimaan_bruto']['source']);
        $this->assertSame('KPI F-11', $report['summary']['refund']['source']);
    }

    public function test_pdf_and_xlsx_exports_agree_with_report_numbers(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 50]]);
        $this->paymentAt($order, $master['cash'], 100000, '2026-11-05 09:00:00', 100000, 'dp');
        $this->paymentAt($order, $master['cash'], 400000, '2026-11-12 09:00:00', 400000);
        $refund = $this->paidRefund($order, 50000, 'expired_funds');
        $refund->update(['paid_at' => '2026-11-13 09:00:00']);

        $report = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-01?period=monthly')
            ->assertOk()
            ->json('data');

        $this->assertMoney(500000, $report['summary']['penerimaan_bruto']['value']);
        $this->assertMoney(50000, $report['summary']['refund']['value']);
        $this->assertMoney(450000, $report['summary']['penerimaan_neto']['value']);

        $xlsx = $this->actingAs($owner, 'sanctum')
            ->get('/api/v2/reports/RPT-01/export?period=monthly&format=xlsx')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('X-Report-ID', 'RPT-01')
            ->assertHeader('X-Export-Format', 'xlsx');

        $parts = $this->xlsxParts($xlsx->getContent());
        $this->assertArrayHasKey('xl/workbook.xml', $parts);
        $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $parts);
        $this->assertArrayHasKey('xl/worksheets/sheet2.xml', $parts);
        $this->assertStringContainsString('name="Ringkasan"', $parts['xl/workbook.xml']);
        $this->assertStringContainsString('name="Detail"', $parts['xl/workbook.xml']);

        $summaryValues = $this->xlsxNumbers($parts['xl/worksheets/sheet1.xml']);
        $detailValues = $this->xlsxNumbers($parts['xl/worksheets/sheet2.xml']);

        foreach ([500000.0, 50000.0, 450000.0, 100000.0, 400000.0] as $expected) {
            $this->assertTrue(
                in_array($expected, $summaryValues, true) || in_array($expected, $detailValues, true),
                "Nilai {$expected} tidak ditemukan di XLSX."
            );
        }

        $pdf = $this->actingAs($owner, 'sanctum')
            ->get('/api/v2/reports/RPT-01/export?period=monthly&format=pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Report-ID', 'RPT-01')
            ->assertHeader('X-Export-Format', 'pdf');

        $pdfBinary = $pdf->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfBinary);
        $pdfText = $this->pdfText($pdfBinary);
        $this->assertStringContainsString('Rp 500.000,00', $pdfText);
        $this->assertStringContainsString('Rp 50.000,00', $pdfText);
        $this->assertStringContainsString('Rp 450.000,00', $pdfText);
        $this->assertStringContainsString('Rp 100.000,00', $pdfText);
        $this->assertStringContainsString('Rp 400.000,00', $pdfText);
    }

    public function test_daily_weekly_monthly_and_yearly_comparisons_use_controlled_clock(): void
    {
        $this->setClock('2026-11-15 12:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 50]]);
        $this->paymentAt($order, $master['cash'], 110000, '2026-11-15 10:00:00');
        $this->paymentAt($order, $master['cash'], 140000, '2026-11-14 10:00:00');
        $this->paymentAt($order, $master['cash'], 60000, '2026-11-06 10:00:00');
        $this->paymentAt($order, $master['cash'], 100000, '2026-10-15 10:00:00');
        $this->paymentAt($order, $master['cash'], 50000, '2025-11-15 10:00:00');

        $this->assertSame(5, Pembayaran::where('status_pembayaran', 'berhasil')->count());
        $this->assertMoney(460000, Pembayaran::where('status_pembayaran', 'berhasil')->sum('amount_applied'));

        $expectations = [
            'daily' => [110000, 140000, -30000, -21.43],
            'weekly' => [250000, 60000, 190000, 316.67],
            'monthly' => [310000, 100000, 210000, 210],
            'yearly' => [410000, 50000, 360000, 720],
        ];

        foreach ($expectations as $period => [$current, $previous, $change, $changePercent]) {
            $response = $this->actingAs($owner, 'sanctum')
                ->getJson('/api/v2/kpi?period='.$period.'&compare=true&only[]=F-04')
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.period.type', $period)
                ->assertJsonPath('data.metrics.F-04.value', $current)
                ->assertJsonPath('data.metrics.F-04.previous_value', $previous)
                ->assertJsonPath('data.metrics.F-04.change', $change)
                ->assertJsonPath('data.metrics.F-04.change_percent', $changePercent)
                ->json('data');

            $this->assertNotNull($response['metrics']['F-04']['previous_period']['start']);
            $this->assertNotNull($response['metrics']['F-04']['previous_period']['end']);
        }
    }

    public function test_karyawan_and_kurir_see_only_scoped_kpis_and_tasks(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();

        $karyawan = $this->userWithRole('karyawan');
        $kurir = $this->userWithRole('kurir');
        $otherCourier = $this->userWithRole('kurir');

        AntarJemput::factory()->create([
            'id_kurir' => $kurir->id,
            'jenis_antar_jemput' => 'penjemputan',
            'status_antar_jemput' => 'selesai',
            'jadwal' => '2026-11-20 09:00:00',
            'tanggal_selesai' => '2026-11-20 10:00:00',
        ]);
        AntarJemput::factory()->create([
            'id_kurir' => $otherCourier->id,
            'jenis_antar_jemput' => 'penjemputan',
            'status_antar_jemput' => 'selesai',
            'jadwal' => '2026-11-20 11:00:00',
            'tanggal_selesai' => '2026-11-20 12:00:00',
        ]);

        $this->assertSame(2, AntarJemput::whereNotNull('id_kurir')->count());
        $this->assertSame(1, AntarJemput::where('id_kurir', $kurir->id)->count());

        $staffMetrics = $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=O-01&only[]=F-08')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('data.metrics');

        $this->assertArrayHasKey('O-01', $staffMetrics);
        $this->assertArrayHasKey('F-08', $staffMetrics);
        $this->assertArrayNotHasKey('F-04', $staffMetrics);
        $this->assertArrayNotHasKey('C-01', $staffMetrics);

        $this->actingAs($kurir, 'sanctum')
            ->getJson('/api/v2/kpi/F-04?period=monthly&code=F-04')
            ->assertForbidden();

        $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v2/kpi/F-04?period=monthly&code=F-04')
            ->assertForbidden();

        $this->actingAs($karyawan, 'sanctum')
            ->getJson('/api/v2/dashboard/owner?period=monthly')
            ->assertForbidden();

        $this->actingAs($kurir, 'sanctum')
            ->getJson('/api/v2/dashboard/operational?period=monthly')
            ->assertForbidden();
    }

    public function test_monthly_cohort_uses_customer_id_and_marks_unfinished_observation(): void
    {
        $this->setClock('2026-11-15 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $sharedPhone = '081234567890';
        $returning = Customer::factory()->create(['no_hp' => $sharedPhone]);
        $notReturning = Customer::factory()->create(['no_hp' => $sharedPhone]);

        $this->assertNotSame($returning->id_customer, $notReturning->id_customer);
        $this->assertSame($sharedPhone, $returning->no_hp);
        $this->assertSame($sharedPhone, $notReturning->no_hp);

        foreach ([
            [$returning, '2026-10-05 09:00:00'],
            [$notReturning, '2026-10-06 09:00:00'],
            [$returning, '2026-11-05 09:00:00'],
        ] as [$customer, $moment]) {
            $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 2]], [
                'customer_id' => $customer->id_customer,
                'status_pesanan' => 'selesai',
                'tanggal_masuk' => $moment,
            ]);
            $this->assertSame($customer->id_customer, $order->customer->id_customer);
        }

        $this->assertSame(3, Pesanan::whereNotNull('customer_id')->count());

        $report = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-08?period=custom&from=2026-10-01&to=2026-10-31&kohort=2026-10')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.metadata.period.cohort_observation_complete', false)
            ->assertJsonPath('data.summary.pelanggan_aktif.value', 2)
            ->assertJsonPath('data.summary.pelanggan_baru.value', 2)
            ->assertJsonPath('data.summary.retensi_kohort.value', 0.5)
            ->assertJsonPath('data.summary.retensi_kohort.note', 'Belum final')
            ->json('data');

        $this->assertCount(2, $report['details']);
        foreach ($report['details'] as $detail) {
            $this->assertSame('2026-10', $detail['kohort']);
            $this->assertSame('Belum final', $detail['status_data']);
        }
        $this->assertSame(
            1,
            count(array_filter($report['details'], static fn (array $row): bool => (bool) $row['retensi_m1']))
        );
    }

    public function test_kpi_metric_route_accepts_the_path_code_without_a_query_parameter(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi/F-04?period=monthly')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.metric.code', 'F-04');
    }

    public function test_kpi_all_metrics_endpoint_handles_ratio_metrics_without_fatal_error(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.metrics.O-09.unit', 'percent')
            ->assertJsonPath('data.metrics.C-05.unit', 'percent');
    }

    public function test_logistics_kpi_metrics_do_not_fatal_on_static_closure(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $courier = $this->userWithRole('kurir');

        AntarJemput::factory()->create([
            'id_kurir' => $courier->id,
            'jenis_antar_jemput' => 'penjemputan',
            'status_antar_jemput' => 'selesai',
            'jadwal' => '2026-11-20 09:00:00',
            'tanggal_selesai' => '2026-11-20 10:00:00',
        ]);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=L-04')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.metrics.L-04.code', 'L-04')
            ->assertJsonPath('data.metrics.L-04.value', 1);
    }

    public function test_refund_paid_after_cancellation_remains_f11_but_not_f12(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 30]], [
            'status_pesanan' => 'dibatalkan',
            'tanggal_masuk' => '2026-11-02 08:00:00',
        ]);
        $this->paymentAt($order, $master['cash'], 300000, '2026-11-05 09:00:00', 350000);
        $refund = $this->paidRefund($order, 120000);
        $refund->update(['paid_at' => '2026-11-10 12:00:00']);

        $metrics = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-04&only[]=F-05&only[]=F-11&only[]=F-12&only[]=F-14&only[]=R-02&only[]=F-22')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-04.value', 0)
            ->assertJsonPath('data.metrics.F-04.extra.breakdown.recognized', 0)
            ->assertJsonPath('data.metrics.F-04.extra.breakdown.cancelled', 300000)
            ->assertJsonPath('data.metrics.F-05.value', 350000)
            ->assertJsonPath('data.metrics.F-05.extra.breakdown.cancelled_order_cash_received', 350000)
            ->assertJsonPath('data.metrics.F-11.value', 120000)
            ->assertJsonPath('data.metrics.F-11.extra.breakdown.all_paid', 120000)
            ->assertJsonPath('data.metrics.F-11.extra.breakdown.recognized', 0)
            ->assertJsonPath('data.metrics.F-11.extra.breakdown.cancelled_order', 120000)
            ->assertJsonPath('data.metrics.R-02.value', 120000)
            ->assertJsonPath('data.metrics.F-12.value', 0)
            ->assertJsonPath('data.metrics.F-12.extra.refund', 0)
            ->assertJsonPath('data.metrics.F-12.extra.breakdown.cancelled_order_refund_excluded', 120000)
            ->assertJsonPath('data.metrics.F-14.value', 0)
            ->assertJsonPath('data.metrics.F-22.value', 0)
            ->json('data.metrics');

        $this->assertSame(0.0, (float) $metrics['F-04']['value']);
        $this->assertSame(120000.0, (float) $metrics['F-11']['value']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-11?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.summary.penerimaan_bruto.value', 0)
            ->assertJsonPath('data.summary.penerimaan_bruto.source', 'KPI F-04')
            ->assertJsonPath('data.summary.refund.value', 120000)
            ->assertJsonPath('data.summary.pendapatan_aktual.value', 0);
    }

    public function test_order_cancelled_after_refund_paid_keeps_cash_but_excludes_recognized_revenue(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 20]]);
        $this->paymentAt($order, $master['transfer'], 200000, '2026-11-04 09:00:00', 200000);
        $refund = $this->paidRefund($order, 50000);
        $refund->update(['paid_at' => '2026-11-08 12:00:00']);

        // Urutan penting: refund dibayarkan lebih dulu, pesanan baru dibatalkan.
        $order->update(['status_pesanan' => 'dibatalkan']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-04&only[]=F-05&only[]=F-11&only[]=F-12&only[]=F-14')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-04.value', 0)
            ->assertJsonPath('data.metrics.F-05.value', 200000)
            ->assertJsonPath('data.metrics.F-11.value', 50000)
            ->assertJsonPath('data.metrics.F-12.value', 0)
            ->assertJsonPath('data.metrics.F-14.value', 0);

        $this->assertSame('dibatalkan', $order->fresh()->status_pesanan);
    }

    public function test_f22_reports_unpaid_refund_obligation_at_period_end(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]]);

        Refund::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'nominal' => 75000,
            'status' => 'diajukan',
            'paid_at' => null,
            'created_at' => '2026-11-10 09:00:00',
        ]);
        Refund::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'nominal' => 50000,
            'status' => 'disetujui',
            'paid_at' => '2026-12-05 09:00:00',
            'created_at' => '2026-11-12 09:00:00',
        ]);
        $this->paidRefund($order, 25000)->update(['paid_at' => '2026-11-13 09:00:00']);
        Refund::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'nominal' => 90000,
            'status' => 'diajukan',
            'paid_at' => null,
            'void_at' => '2026-11-15 09:00:00',
            'created_at' => '2026-11-11 09:00:00',
        ]);
        Refund::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'nominal' => 60000,
            'status' => 'diajukan',
            'paid_at' => null,
            'created_at' => '2026-12-02 09:00:00',
        ]);

        $metrics = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-22&only[]=F-11')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-22.value', 125000)
            ->assertJsonPath('data.metrics.F-22.extra.breakdown.unpaid_refund', 125000)
            ->assertJsonPath('data.metrics.F-22.extra.breakdown.count', 2)
            ->assertJsonPath('data.metrics.F-11.value', 25000)
            ->json('data.metrics');

        $this->assertSame(125000.0, (float) $metrics['F-22']['value']);
        $this->assertNotNull($master['cash']);
    }

    public function test_qd13_uses_the_shared_void_register_with_jenis_data_filter(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 5]]);
        $payment = $this->paymentAt($order, $master['cash'], 50000, '2026-11-05 09:00:00');
        $payment->update([
            'void_at' => '2026-11-15 09:00:00',
            'void_by' => $owner->id,
            'void_reason' => 'UAT QD-13 pembayaran',
        ]);

        $voidOrder = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 2]]);
        $voidOrder->update([
            'void_at' => '2026-11-16 09:00:00',
            'void_by' => $owner->id,
            'void_reason' => 'UAT QD-13 pesanan',
        ]);

        $refund = $this->paidRefund($order, 10000);
        $refund->update([
            'paid_at' => '2026-11-10 09:00:00',
            'void_at' => '2026-11-17 09:00:00',
            'void_by' => $owner->id,
            'void_reason' => 'UAT QD-13 refund',
        ]);

        /** @var KpiService $service */
        $service = app(KpiService::class);
        $allVoid = $service->all([
            'period' => 'monthly',
            'only' => ['QD-13'],
        ]);
        $paymentVoid = $service->all([
            'period' => 'monthly',
            'only' => ['QD-13'],
            'jenis_data' => 'pembayaran',
        ]);

        $this->assertSame(3, (int) $allVoid['QD-13']['value']);
        $this->assertSame(1, (int) $paymentVoid['QD-13']['value']);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-12?period=monthly&jenis_data=pembayaran')
            ->assertOk()
            ->assertJsonPath('data.summary.total_data_void.value', 1)
            ->assertJsonCount(1, 'data.details');
    }

    public function test_readiness_is_exposed_for_definitions_and_metrics(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $definitions = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi/definitions')
            ->assertOk()
            ->assertJsonCount(95, 'data.definitions')
            ->assertJsonPath('data.definitions.F-04.readiness', 'Siap')
            ->assertJsonPath('data.definitions.F-05.readiness', 'Siap')
            ->assertJsonPath('data.definitions.F-11.readiness', 'Siap')
            ->assertJsonPath('data.definitions.F-12.readiness', 'Siap')
            ->assertJsonPath('data.definitions.F-14.readiness', 'Siap')
            ->assertJsonPath('data.definitions.F-22.readiness', 'Siap')
            ->assertJsonPath('data.definitions.C-05.readiness', 'Siap')
            ->assertJsonPath('data.definitions.C-09.readiness', 'Siap')
            ->json('data.definitions');

        $this->assertArrayHasKey('F-22', $definitions);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/kpi?period=monthly&only[]=F-04&only[]=F-22&only[]=C-05')
            ->assertOk()
            ->assertJsonPath('data.metrics.F-04.readiness', 'Siap')
            ->assertJsonPath('data.metrics.F-22.readiness', 'Siap')
            ->assertJsonPath('data.metrics.C-05.readiness', 'Siap');
    }

    public function test_rpt13_keeps_count_and_rupiah_entries_separate(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 40]]);

        Pembayaran::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $master['transfer']->id_metode_pembayaran,
            'kode_metode' => 'transfer_bank',
            'status_pembayaran' => 'menunggu',
            'tanggal_pembayaran' => '2026-11-20 09:00:00',
            'amount_applied' => 0,
            'amount_received' => 150000,
            'jumlah_bayar' => 150000,
            'expires_at' => '2026-11-20 10:30:00',
        ]);
        Pembayaran::factory()->create([
            'id_pesanan' => $order->id_pesanan,
            'id_metode_pembayaran' => $master['qris']->id_metode_pembayaran,
            'kode_metode' => 'qris',
            'status_pembayaran' => 'kedaluwarsa',
            'tanggal_pembayaran' => '2026-11-20 08:00:00',
            'amount_applied' => 0,
            'amount_received' => 80000,
            'jumlah_bayar' => 80000,
            'expired_at' => '2026-11-20 09:55:00',
        ]);

        /** @var ReportKpiBridge $bridge */
        $bridge = app(ReportKpiBridge::class);
        $this->assertTrue($bridge->compatible(['unit' => 'rupiah'], ['unit' => 'rupiah']));
        $this->assertTrue($bridge->compatible(['unit' => 'count'], ['unit' => 'count']));
        $this->assertFalse($bridge->compatible(['unit' => 'count'], ['unit' => 'rupiah']));
        $this->assertFalse($bridge->compatible(['unit' => 'rupiah'], ['unit' => 'count']));
        $this->assertFalse($bridge->compatible(['unit' => 'count'], ['unit' => '']));
        $this->assertFalse($bridge->compatible(['unit' => 'rasio'], ['unit' => 'rupiah']));

        $report = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-13?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.summary.pending.value', 1)
            ->assertJsonPath('data.summary.pending.unit', 'count')
            ->assertJsonPath('data.summary.pending.source', 'Detail laporan')
            ->assertJsonPath('data.summary.kedaluwarsa.value', 1)
            ->assertJsonPath('data.summary.kedaluwarsa.unit', 'count')
            ->assertJsonPath('data.summary.kedaluwarsa.source', 'Detail laporan')
            ->assertJsonPath('data.summary.nominal_pending.value', 150000)
            ->assertJsonPath('data.summary.nominal_pending.unit', 'rupiah')
            ->assertJsonPath('data.summary.nominal_kedaluwarsa.value', 80000)
            ->assertJsonPath('data.summary.nominal_kedaluwarsa.unit', 'rupiah')
            ->assertJsonPath('data.summary.nominal_tampilan_pending.value', 230000)
            ->assertJsonPath('data.summary.amount_applied.value', 0);

        $data = $report->json('data');
        $this->assertArrayHasKey('kpi_reference', $data['summary']['pending']);
        $this->assertSame('rupiah', $data['summary']['pending']['kpi_reference']['unit']);
    }

    public function test_rpt11_label_and_utc_metadata_are_consistent_in_api_and_exports(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');

        $order = $this->isolatedOrder([['harga' => 10000, 'jumlah' => 10]]);
        $this->paymentAt($order, $master['cash'], 100000, '2026-11-05 09:00:00');
        $refund = $this->paidRefund($order, 15000);
        $refund->update(['paid_at' => '2026-11-10 09:00:00']);

        $report = $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-11?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.metadata.timezone', 'UTC')
            ->assertJsonPath('data.metadata.business_timezone', 'Asia/Jakarta')
            ->assertJsonPath('data.summary.selisih_pendapatan_dan_pengeluaran.label', 'Selisih Pendapatan dan Pengeluaran')
            ->json('data');

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
            (string) $report['metadata']['printed_at']
        );
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
            (string) $report['metadata']['printed_at_iso']
        );
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
            (string) $report['metadata']['period']['start']
        );

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v2/reports/RPT-11/drilldown?period=monthly')
            ->assertOk()
            ->assertJsonPath('data.metadata.timezone', 'UTC')
            ->assertJsonPath('data.summary.selisih_pendapatan_dan_pengeluaran.label', 'Selisih Pendapatan dan Pengeluaran');

        $pdf = $this->actingAs($owner, 'sanctum')
            ->get('/api/v2/reports/RPT-11/export?period=monthly&format=pdf')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Selisih Pendapatan dan Pengeluaran', $this->pdfText($pdf));

        $xlsx = $this->actingAs($owner, 'sanctum')
            ->get('/api/v2/reports/RPT-11/export?period=monthly&format=xlsx')
            ->assertOk()
            ->getContent();
        $parts = $this->xlsxParts($xlsx);
        $this->assertStringContainsString('Selisih Pendapatan dan Pengeluaran', $parts['xl/worksheets/sheet1.xml']);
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
        string $jenis = 'pelunasan',
    ): Pembayaran {
        $payment = $this->successfulPayment($order, $applied, $method, $received);
        $payment->update([
            'tanggal_pembayaran' => $at,
            'jenis_pembayaran' => $jenis,
        ]);

        return $payment->refresh();
    }

    private function pdfText(string $binary): string
    {
        $text = '';

        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $binary, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = @gzuncompress($stream);
                $stream = $decoded === false ? $stream : $decoded;
                $text .= $this->decodePdfStrings($stream)."\n";
            }
        }

        return $text;
    }

    private function decodePdfStrings(string $stream): string
    {
        $decoded = preg_replace_callback('/\(([^()]*)\)/s', static function (array $match): string {
            $raw = (string) $match[1];

            if (str_contains($raw, "\0") && strlen($raw) % 2 === 0) {
                $utf8 = mb_convert_encoding($raw, 'UTF-8', 'UTF-16BE');

                if (is_string($utf8)) {
                    return $utf8;
                }
            }

            return $raw;
        }, $stream);

        return is_string($decoded) ? $decoded : $stream;
    }

    /**
     * @return array<string, string>
     */
    private function xlsxParts(string $binary): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'bi-test-xlsx-');
        file_put_contents($path, $binary);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);

        $parts = [];
        for ($index = 0; $index < $zip->numFiles; $index += 1) {
            $name = $zip->getNameIndex($index);
            if ($name !== false) {
                $parts[$name] = (string) $zip->getFromIndex($index);
            }
        }

        $zip->close();
        @unlink($path);

        return $parts;
    }

    /**
     * @return list<float>
     */
    private function xlsxNumbers(string $sheetXml): array
    {
        preg_match_all('/<v>([^<]+)<\/v>/', $sheetXml, $matches);

        return array_values(array_map(
            static fn (string $value): float => (float) $value,
            array_filter($matches[1], static fn (string $value): bool => is_numeric($value))
        ));
    }
}
