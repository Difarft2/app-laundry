<?php

namespace App\Services\V2\Finance;

use App\Models\V2\FinanceTarget;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Carbon;

/**
 * FinanceTarget is RETIRED as an active feature.
 *
 * Historical `finance_targets` rows are preserved and still read for internal
 * P5 summary computation (target achievement), but there is no public endpoint
 * and no write path. The table, historical migration and existing data are
 * intentionally kept untouched.
 */
final class FinanceTargetService
{
    public function __construct(
        private readonly BiNumberService $numbers,
        private readonly ProfitLossService $pl,
    ) {}

    /** @return array<string,mixed> */
    public function list(?string $periodMonth = null): array
    {
        $query = FinanceTarget::query()->with('revisions');

        if ($periodMonth) {
            $query->where('period_month', $periodMonth);
        }

        $items = $query->orderByDesc('period_month')->get()
            ->map(fn (FinanceTarget $target) => $this->serialize($target))
            ->values()
            ->all();

        return ['items' => $items];
    }

    /** @return array<string,mixed> */
    public function serialize(FinanceTarget $target): array
    {
        [$from, $to] = $this->monthRange($target->period_month);
        $actual = $this->pl->summarize($from, $to);
        $rows = [];

        foreach ([
            ['key' => 'pendapatan_jasa', 'label' => 'Pendapatan Jasa', 'target' => $target->target_pendapatan_jasa, 'actual' => $actual['pendapatan_jasa'] ?? 0],
            ['key' => 'pendapatan_bersih', 'label' => 'Pendapatan Bersih', 'target' => $target->target_pendapatan_bersih, 'actual' => $actual['pendapatan_bersih'] ?? 0],
            ['key' => 'laba_bersih', 'label' => 'Laba Bersih', 'target' => $target->target_laba_bersih, 'actual' => $actual['laba_bersih'] ?? 0],
        ] as $row) {
            $targetValue = $this->numbers->money($row['target']);
            $actualValue = $this->numbers->money($row['actual']);
            $pct = $targetValue <= 0.0 ? null : $this->numbers->money(($actualValue / $targetValue) * 100);

            $rows[] = [
                'key' => $row['key'],
                'label' => $row['label'],
                'target' => $targetValue,
                'actual' => $actualValue,
                'remaining' => $this->numbers->money($targetValue - $actualValue),
                'achievement_percent' => $pct,
            ];
        }

        return [
            'id_finance_target' => $target->id_finance_target,
            'period_month' => $target->period_month,
            'status' => $target->status,
            'notes' => $target->notes,
            'targets' => $rows,
            'updated_by_name' => $target->updated_by_name,
            'updated_at' => optional($target->updated_at)->toDateTimeString(),
            'revisions' => $target->relationLoaded('revisions')
                ? $target->revisions->sortByDesc('occurred_at')->values()->map(fn ($revision) => [
                    'action' => $revision->action,
                    'reason' => $revision->reason,
                    'actor_name' => $revision->actor_name,
                    'occurred_at' => optional($revision->occurred_at)->toDateTimeString(),
                    'before_snapshot' => $revision->before_snapshot,
                    'after_snapshot' => $revision->after_snapshot,
                ])->all()
                : [],
        ];
    }

    /** @return array{0:string,1:string} */
    private function monthRange(string $periodMonth): array
    {
        $month = $this->normalizeMonth($periodMonth);
        $start = Carbon::createFromFormat('Y-m', $month, 'Asia/Jakarta')->startOfMonth();

        return [$start->toDateString(), $start->endOfMonth()->toDateString()];
    }

    private function normalizeMonth(string $month): string
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            // Should not happen for stored historical rows; keep read robust.
            return now()->format('Y-m');
        }

        return $month;
    }
}
