<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\FinanceTarget;
use App\Models\V2\FinanceTargetRevision;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceTargetService
{
    public function __construct(private readonly BiClock $clock, private readonly BiNumberService $numbers, private readonly BiAuditService $audit, private readonly ProfitLossService $pl) {}

    /** @return array<string,mixed> */
    public function list(?string $periodMonth = null): array
    {
        $q = FinanceTarget::query()->with('revisions');
        if ($periodMonth) $q->where('period_month', $periodMonth);
        $items = $q->orderByDesc('period_month')->get()->map(fn($t)=>$this->serialize($t))->values()->all();
        return ['items' => $items];
    }

    /** @param array<string,mixed> $data */
    public function upsert(array $data, User $actor): FinanceTarget
    {
        return DB::transaction(function () use ($data, $actor): FinanceTarget {
            $periodMonth = $this->normalizeMonth((string)($data['period_month'] ?? ''));
            $reason = trim((string)($data['reason'] ?? ''));
            $payload = [
                'period_month' => $periodMonth,
                'target_pendapatan_jasa' => $this->moneyNonNegative($data['target_pendapatan_jasa'] ?? 0, 'target_pendapatan_jasa'),
                'target_pendapatan_bersih' => $this->moneyNonNegative($data['target_pendapatan_bersih'] ?? 0, 'target_pendapatan_bersih'),
                'target_laba_bersih' => $this->moneyNonNegative($data['target_laba_bersih'] ?? 0, 'target_laba_bersih'),
                'notes' => $data['notes'] ?? null,
                'status' => $data['status'] ?? 'active',
                'updated_by' => $actor->id, 'updated_by_name' => $actor->name,
            ];
            $existing = FinanceTarget::query()->where('period_month', $periodMonth)->lockForUpdate()->first();
            $now = $this->clock->now();
            if (!$existing) {
                $payload['created_by'] = $actor->id; $payload['created_by_name'] = $actor->name;
                $target = FinanceTarget::create($payload);
                $this->revision($target, 'created', [], $target->toArray(), $reason, $actor, $now);
                $this->audit->record('finance_target', $target->id_finance_target, 'create', $actor, $reason, [], $target->toArray());
                return $target;
            }
            $before = $existing->toArray();
            $existing->fill($payload)->save();
            $fresh = $existing->fresh();
            $this->revision($fresh, 'updated', $before, $fresh->toArray(), $reason, $actor, $now);
            $this->audit->record('finance_target', $fresh->id_finance_target, 'update', $actor, $reason, $before, $fresh->toArray());
            return $fresh;
        });
    }

    /** @return array<string,mixed> */
    public function serialize(FinanceTarget $t): array
    {
        [$from, $to] = $this->monthRange($t->period_month);
        $actual = $this->pl->summarize($from, $to);
        $rows = [];
        foreach ([
            ['key'=>'pendapatan_jasa','label'=>'Pendapatan Jasa','target'=>$t->target_pendapatan_jasa,'actual'=>$actual['pendapatan_jasa'] ?? 0],
            ['key'=>'pendapatan_bersih','label'=>'Pendapatan Bersih','target'=>$t->target_pendapatan_bersih,'actual'=>$actual['pendapatan_bersih'] ?? 0],
            ['key'=>'laba_bersih','label'=>'Laba Bersih','target'=>$t->target_laba_bersih,'actual'=>$actual['laba_bersih'] ?? 0],
        ] as $r) {
            $target = $this->numbers->money($r['target']); $act = $this->numbers->money($r['actual']);
            $pct = $target <= 0.0 ? null : $this->numbers->money(($act / $target) * 100);
            $rows[] = ['key'=>$r['key'],'label'=>$r['label'],'target'=>$target,'actual'=>$act,'remaining'=>$this->numbers->money($target - $act),'achievement_percent'=>$pct];
        }
        return [
            'id_finance_target'=>$t->id_finance_target,'period_month'=>$t->period_month,'status'=>$t->status,'notes'=>$t->notes,
            'targets'=>$rows,'updated_by_name'=>$t->updated_by_name,'updated_at'=>optional($t->updated_at)->toDateTimeString(),
            'revisions'=>$t->relationLoaded('revisions') ? $t->revisions->sortByDesc('occurred_at')->values()->map(fn($r)=>[
                'action'=>$r->action,'reason'=>$r->reason,'actor_name'=>$r->actor_name,'occurred_at'=>optional($r->occurred_at)->toDateTimeString(),'before_snapshot'=>$r->before_snapshot,'after_snapshot'=>$r->after_snapshot
            ])->all() : [],
        ];
    }

    private function monthRange(string $periodMonth): array
    {
        $m = $this->normalizeMonth($periodMonth);
        $start = \Carbon\CarbonImmutable::createFromFormat('Y-m', $m, 'Asia/Jakarta')->startOfMonth();
        return [$start->toDateString(), $start->endOfMonth()->toDateString()];
    }

    private function normalizeMonth(string $month): string
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) throw ValidationException::withMessages(['period_month' => 'Periode bulan harus format YYYY-MM.']);
        return $month;
    }

    private function moneyNonNegative($v, string $field): float
    { $n = $this->numbers->money($v); if ($n < 0) throw ValidationException::withMessages([$field => 'Nilai target tidak boleh negatif.']); return $n; }

    private function revision(FinanceTarget $t, string $action, array $before, array $after, ?string $reason, User $actor, $now): void
    {
        FinanceTargetRevision::create(['finance_target_id'=>$t->id_finance_target,'action'=>$action,'before_snapshot'=>$before,'after_snapshot'=>$after,'reason'=>$reason ?: null,'actor_id'=>$actor->id,'actor_name'=>$actor->name,'occurred_at'=>$now]);
    }
}
