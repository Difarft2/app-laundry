<?php

namespace App\Console\Commands;

use App\Services\V2\Finance\AlertEvaluatorService;
use Illuminate\Console\Command;

class EvaluateFinanceAlertsCommand extends Command
{
    protected $signature = 'finance:evaluate-alerts';
    protected $description = 'Evaluate P5 finance alerts (read-only evaluator, idempotent).';

    public function handle(AlertEvaluatorService $evaluator): int
    {
        $stats = $evaluator->evaluate();
        $this->info('Alert evaluation completed: ' . json_encode($stats));
        return self::SUCCESS;
    }
}
