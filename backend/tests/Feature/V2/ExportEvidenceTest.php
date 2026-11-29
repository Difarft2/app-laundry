<?php

namespace Tests\Feature\V2;

use App\Models\Pengeluaran;
use Tests\V2TestCase;
use ZipArchive;

/**
 * Bukti ekspor UAT berbasis data sintetis. Test selalu memvalidasi isi;
 * berkas PDF/XLSX/JSON hanya ditulis bila UAT_WRITE_EXPORT_EVIDENCE=1.
 */
final class ExportEvidenceTest extends V2TestCase
{
    public function test_pdf_xlsx_and_json_evidence_use_uat_prefixed_synthetic_data(): void
    {
        $this->setClock('2026-11-20 10:00:00');
        $master = $this->seedMasterData();
        $owner = $this->userWithRole('owner');
        $owner->update(['name' => 'UAT-OWNER-EVIDENCE']);

        $order = $this->orderWithLines([['harga' => 10000, 'jumlah' => 25]], [
            'kode_pesanan' => 'UAT-ORDER-0001',
            'status_pesanan' => 'selesai',
            'tanggal_masuk' => '2026-11-02 08:00:00',
            'tanggal_selesai' => '2026-11-10 08:00:00',
        ]);
        $order->pembayaran()->delete();

        $payment = $this->successfulPayment($order, 250000, $master['cash'], 250000);
        $payment->update([
            'kode_pembayaran' => 'UAT-PAY-0001',
            'tanggal_pembayaran' => '2026-11-05 09:00:00',
            'jenis_pembayaran' => 'pelunasan',
        ]);

        $refund = $this->paidRefund($order, 25000);
        $refund->update([
            'kode_refund' => 'UAT-REFUND-0001',
            'paid_at' => '2026-11-12 09:00:00',
        ]);

        $expense = Pengeluaran::factory()->create([
            'kode_pengeluaran' => 'UAT-EXPENSE-0001',
            'kategori_id' => $master['kategori']->id,
            'jumlah' => 10000,
            'tanggal' => '2026-11-13',
            'status_pengeluaran' => 'berlaku',
            'biaya_benar_dikeluarkan' => true,
            'is_automatic' => false,
        ]);

        $this->assertStringStartsWith('UAT-', (string) $order->kode_pesanan);
        $this->assertStringStartsWith('UAT-', (string) $payment->fresh()->kode_pembayaran);
        $this->assertStringStartsWith('UAT-', (string) $refund->fresh()->kode_refund);
        $this->assertStringStartsWith('UAT-', (string) $expense->kode_pengeluaran);

        $writeEvidence = filter_var(env('UAT_WRITE_EXPORT_EVIDENCE', false), FILTER_VALIDATE_BOOLEAN);
        $directory = base_path('storage/app/bi-v2-uat-evidence');

        if ($writeEvidence && ! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        foreach (['RPT-01', 'RPT-11'] as $reportId) {
            $report = $this->actingAs($owner, 'sanctum')
                ->getJson('/api/v2/reports/'.$reportId.'?period=monthly')
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.metadata.report_id', $reportId)
                ->assertJsonPath('data.metadata.timezone', 'UTC')
                ->json('data');

            $encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->assertIsString($encoded);
            $this->assertStringContainsString('UAT-', $encoded);

            $pdf = $this->actingAs($owner, 'sanctum')
                ->get('/api/v2/reports/'.$reportId.'/export?period=monthly&format=pdf')
                ->assertOk()
                ->assertHeader('X-Report-ID', $reportId)
                ->assertHeader('X-Export-Format', 'pdf')
                ->getContent();
            $this->assertStringStartsWith('%PDF-', $pdf);

            $xlsx = $this->actingAs($owner, 'sanctum')
                ->get('/api/v2/reports/'.$reportId.'/export?period=monthly&format=xlsx')
                ->assertOk()
                ->assertHeader('X-Report-ID', $reportId)
                ->assertHeader('X-Export-Format', 'xlsx')
                ->getContent();

            $parts = $this->xlsxParts($xlsx);
            $this->assertArrayHasKey('xl/worksheets/sheet1.xml', $parts);
            $this->assertArrayHasKey('xl/worksheets/sheet2.xml', $parts);
            $this->assertStringContainsString('Ringkasan', $parts['xl/workbook.xml']);
            $this->assertStringContainsString('Detail', $parts['xl/workbook.xml']);
            // Ringkasan memuat nama pembuat UAT; detail RPT-01 memuat kode
            // pesanan UAT. RPT-11 tidak membawa kode transaksi di detailnya.
            $this->assertStringContainsString('UAT-', $parts['xl/worksheets/sheet1.xml']);
            if ($reportId === 'RPT-01') {
                $this->assertStringContainsString('UAT-', $parts['xl/worksheets/sheet2.xml']);
            }

            if ($writeEvidence) {
                file_put_contents($directory.'/'.$reportId.'.json', $encoded."\n");
                file_put_contents($directory.'/'.$reportId.'.pdf', $pdf);
                file_put_contents($directory.'/'.$reportId.'.xlsx', $xlsx);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function xlsxParts(string $binary): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'bi-evidence-xlsx-');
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
}
