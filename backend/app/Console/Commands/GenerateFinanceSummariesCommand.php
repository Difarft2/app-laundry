<?php

namespace App\Console\Commands;

use App\Services\V2\Finance\FinanceSummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class GenerateFinanceSummariesCommand extends Command
{
    protected $signature = 'finance:generate-summaries {--type=all : daily|weekly|monthly|all} {--catch-up : Run catch-up for recent missed windows}';
    protected $description = 'Generate P5 periodic finance summaries (idempotent).';

    public function handle(FinanceSummaryService $summaries): int
    {
        $type = (string)$this->option('type');
        $catchUp = (bool)$this->option('catch-up');
        $types = $type === 'all' ? ['daily','weekly','monthly'] : [$type];
        $now = CarbonImmutable::now('Asia/Jakarta');

        foreach ($types as $t) {
            if (!in_array($t, ['daily','weekly','monthly'], true)) {
                $this->error("Invalid type: {$t}");
                return self::FAILURE;
            }
            $windows = $this->windowsFor($t, $now, $catchUp);
            foreach ($windows as $w) {
                $trigger = $w['catch_up'] ? 'catch_up' : 'scheduled';
                $result = $summaries->runWindow($t, $w['start'], $w['end'], $trigger, null, $w['catch_up'] ? 'Catch-up otomatis' : 'Scheduler otomatis', false);
                $this->line(sprintf('%s %s..%s %s snapshot=%s v%s deduped=%s',
                    $t, $w['start'], $w['end'], $trigger,
                    $result['snapshot']->id_finance_summary_snapshot,
                    $result['snapshot']->snapshot_version,
                    $result['deduped'] ? 'yes' : 'no'
                ));
            }
        }
        return self::SUCCESS;
    }

    /** @return list<array{start:string,end:string,catch_up:bool}> */
    private function windowsFor(string $type, CarbonImmutable $now, bool $catchUp): array
    {
        $windows = [];
        $count = $catchUp ? 3 : 1; // small bounded catch-up
        for ($i = 1; $i <= $count; $i++) {
            if ($type === 'daily') {
                $d = $now->subDays($i)->toDateString();
                $windows[] = ['start' => $d, 'end' => $d, 'catch_up' => $i > 1];
            } elseif ($type === 'weekly') {
                $end = $now->subWeeks($i)->endOfWeek(CarbonImmutable::MONDAY);
                $start = $end->startOfWeek(CarbonImmutable::MONDAY);
                $windows[] = ['start' => $start->toDateString(), 'end' => $end->toDateString(), 'catch_up' => $i > 1];
            } else {
                $m = $now->subMonthsNoOverflow($i)->startOfMonth();
                $windows[] = ['start' => $m->toDateString(), 'end' => $m->endOfMonth()->toDateString(), 'catch_up' => $i > 1];
            }
        }
        return $windows;
    }
}
