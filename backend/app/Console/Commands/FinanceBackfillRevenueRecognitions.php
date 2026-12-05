<?php

namespace App\Console\Commands;

use App\Models\Pesanan;
use App\Services\V2\Finance\RevenueRecognitionService;
use Illuminate\Console\Command;

class FinanceBackfillRevenueRecognitions extends Command
{
    protected $signature = 'finance:backfill-revenue-recognitions {--dry-run : Tampilkan jumlah kandidat tanpa menulis data}';

    protected $description = 'Backfill idempotent revenue recognition untuk pesanan selesai yang belum memiliki recognition record (menggunakan tanggal existing order).';

    public function handle(RevenueRecognitionService $service): int
    {
        $recognizedIds = \App\Models\V2\FinanceRevenueRecognition::query()
            ->where('status', 'posted')
            ->pluck('id_pesanan');

        $query = Pesanan::query()
            ->where('status_pesanan', 'selesai')
            ->whereNull('void_at')
            ->whereNotIn('id_pesanan', $recognizedIds);

        $count = (clone $query)->count();
        $this->info("Kandidat backfill: {$count}");

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $processed = 0;
        $query->orderBy('id_pesanan')->chunkById(100, function ($orders) use ($service, &$processed) {
            foreach ($orders as $order) {
                $service->recognizeForCompletedOrder($order, null);
                $processed++;
            }
        }, 'id_pesanan');

        $this->info("Backfill selesai. Diproses: {$processed}");
        return self::SUCCESS;
    }
}
