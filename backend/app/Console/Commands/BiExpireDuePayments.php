<?php

namespace App\Console\Commands;

use App\Services\V2\Payment\PaymentAttemptService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class BiExpireDuePayments extends Command
{
    protected $signature = 'bi:payments:expire-due';

    protected $description = 'Kedaluwarsakan attempt pembayaran BI V2 yang sudah melewati batas waktu sebagai actor sistem.';

    public function __construct(private readonly PaymentAttemptService $attempts)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $startedAt = microtime(true);
        $expired = $this->attempts->expireDueAttempts(null);
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        Log::info('bi.scheduler.expire_due', [
            'expired_count' => $expired,
            'duration_ms' => $durationMs,
            'actor' => 'system',
        ]);

        $this->info(sprintf('BI expiry sweep selesai: %d attempt kedaluwarsa dalam %d ms.', $expired, $durationMs));

        return self::SUCCESS;
    }
}
