<?php

namespace App\Console\Commands;

use App\Models\Pesanan;
use App\Models\V2\FinanceRevenueRecognition;
use App\Services\V2\Finance\RevenueRecognitionService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class FinanceBackfillRevenueRecognitions extends Command
{
    protected $signature = 'finance:backfill-revenue-recognitions
        {--apply : Terapkan backfill (tanpa opsi ini, command hanya dry-run)}
        {--database= : Nama database target yang diizinkan; wajib saat --apply dan harus cocok dengan koneksi aktif}';

    protected $description = 'Dry-run default. Backfill idempotent revenue recognition untuk pesanan selesai yang memiliki tanggal penyelesaian kanonik.';

    public function handle(RevenueRecognitionService $service): int
    {
        $apply = (bool) $this->option('apply');
        $connection = (string) config('database.default');
        $db = (string) config("database.connections.{$connection}.database");
        $target = $this->option('database');

        if ($db === 'laundry') {
            $this->error('Ditolak: database "laundry" tidak diizinkan untuk backfill ini.');
            return self::FAILURE;
        }

        if ($apply) {
            if (! is_string($target) || trim($target) === '') {
                $this->error('Opsi --database wajib saat --apply dan harus sama dengan database koneksi aktif.');
                return self::FAILURE;
            }
            if (! hash_equals($db, trim($target))) {
                $this->error("Ditolak: --database ({$target}) tidak cocok dengan koneksi aktif ({$db}).");
                return self::FAILURE;
            }
            if (app()->environment('production')) {
                $this->error('Ditolak: --apply tidak diizinkan pada environment production.');
                return self::FAILURE;
            }
        }

        $recognizedIds = FinanceRevenueRecognition::query()
            ->where('status', 'posted')
            ->pluck('id_pesanan');

        $query = Pesanan::query()
            ->where('status_pesanan', 'selesai')
            ->whereNull('void_at')
            ->whereNotIn('id_pesanan', $recognizedIds);

        $candidates = (clone $query)->orderBy('id_pesanan')->get();

        $rows = [];
        $eligible = 0;
        $skipped = 0;
        foreach ($candidates as $order) {
            $source = null;
            $date = null;
            if ($order->completed_at) {
                $source = 'completed_at';
                $date = $order->completed_at;
            } elseif ($order->tanggal_selesai) {
                $source = 'tanggal_selesai';
                $date = $order->tanggal_selesai;
            }

            $status = $source ? 'eligible' : 'needs_review';
            $reason = $source
                ? "Tanggal sumber: {$source}"
                : 'Tidak ada completed_at/tanggal_selesai yang dapat dibuktikan; tidak akan diposting otomatis.';

            if ($source) {
                $eligible++;
            } else {
                $skipped++;
            }

            $rows[] = [
                $order->id_pesanan,
                $order->kode_pesanan ?? '-',
                $status,
                $source ?? '-',
                $date ? (string) $date : '-',
                $reason,
            ];
        }

        $this->table(['ID', 'Kode', 'Status', 'Sumber Tanggal', 'Tanggal', 'Alasan'], $rows);
        $this->info("Total kandidat: {$candidates->count()} | Eligible: {$eligible} | Needs review: {$skipped}");
        $this->info("Mode: " . ($apply ? 'APPLY' : 'DRY-RUN (default, tidak menulis data)'));

        if (! $apply) {
            return self::SUCCESS;
        }

        $processed = 0;
        $failed = 0;
        foreach ($candidates as $order) {
            if (! $order->completed_at && ! $order->tanggal_selesai) {
                $failed++;
                $this->warn("Skip #{$order->id_pesanan}: tidak ada tanggal penyelesaian kanonik.");
                continue;
            }

            try {
                $service->recognizeForCompletedOrder($order, null);
                $processed++;
            } catch (ValidationException $e) {
                $failed++;
                $this->warn("Skip #{$order->id_pesanan}: " . json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            }
        }

        $this->info("Backfill selesai. Diproses: {$processed} | Dilewati/gagal: {$failed}");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
