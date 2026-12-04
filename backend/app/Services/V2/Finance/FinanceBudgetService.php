<?php

namespace App\Services\V2\Finance;

use App\Models\Pengeluaran;
use App\Models\User;
use App\Models\V2\FinanceBudget;
use App\Models\V2\FinanceBudgetRevision;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceBudgetService
{
    public function __construct(private readonly BiClock $clock, private readonly BiNumberService $numbers, private readonly BiAuditService $audit) {}

    /** @return array<string,mixed> */
    public function list(?string $periodMonth = null): array
    {
        $q = FinanceBudget::query()->with('revisions');
        if ($periodMonth) $q->where('period_month', $periodMonth);
        $budgets = $q->orderByDesc('period_month')->orderBy('category_name')->get();
        return ['items' => $budgets->map(fn ($b) => $this->serialize($b))->values()->all()];
    }

    /** @param array<string,mixed> $data */
    public function upsert(array $data, User $actor): FinanceBudget
    {
        return DB::transaction(function () use ($data, $actor): FinanceBudget {
            $periodMonth = $this->normalizeMonth((string)($data['period_month'] ?? ''));
            $categoryName = trim((string)($data['category_name'] ?? ''));
            $categoryId = isset($data['category_id']) && $data['category_id'] !== '' ? (int)$data['category_id'] : null;
            $amount = $this->numbers->money($data['amount'] ?? 0);
            $warn = $this->numbers->money($data['warning_threshold_percent'] ?? 80);
            $reason = trim((string)($data['reason'] ?? ''));
            if ($categoryName === '') throw ValidationException::withMessages(['category_name' => 'Kategori anggaran wajib diisi.']);
            if ($amount < 0) throw ValidationException::withMessages(['amount' => 'Nominal anggaran tidak boleh negatif.']);
            if ($warn < 0 || $warn > 1000) throw ValidationException::withMessages(['warning_threshold_percent' => 'Ambang peringatan tidak valid.']);

            $existing = FinanceBudget::query()->where('period_month', $periodMonth)->where('category_id', $categoryId)->lockForUpdate()->first();
            $now = $this->clock->now();
            if (!$existing) {
                $budget = FinanceBudget::create([
                    'period_month' => $periodMonth, 'category_id' => $categoryId, 'category_name' => $categoryName,
                    'amount' => $amount, 'warning_threshold_percent' => $warn, 'status' => 'active',
                    'notes' => $data['notes'] ?? null, 'created_by' => $actor->id, 'created_by_name' => $actor->name,
                    'updated_by' => $actor->id, 'updated_by_name' => $actor->name,
                ]);
                $this->revision($budget, 'created', null, $amount, null, $warn, $reason, $actor, $now);
                $this->audit->record('finance_budget', $budget->id_finance_budget, 'create', $actor, $reason, [], $budget->toArray());
                return $budget;
            }

            $before = $existing->toArray();
            $beforeAmount = $this->numbers->money($existing->amount);
            $beforeWarn = $this->numbers->money($existing->warning_threshold_percent);
            $existing->fill([
                'category_name' => $categoryName, 'amount' => $amount, 'warning_threshold_percent' => $warn,
                'notes' => $data['notes'] ?? $existing->notes, 'updated_by' => $actor->id, 'updated_by_name' => $actor->name,
                'status' => $data['status'] ?? $existing->status,
            ])->save();
            $this->revision($existing, 'updated', $beforeAmount, $amount, $beforeWarn, $warn, $reason, $actor, $now);
            $this->audit->record('finance_budget', $existing->id_finance_budget, 'update', $actor, $reason, $before, $existing->fresh()->toArray());
            return $existing->fresh();
        });
    }

    /** @return array<string,mixed> */
    public function serialize(FinanceBudget $b): array
    {
        $actual = $this->actualFor($b->period_month, $b->category_name, $b->category_id);
        $amount = $this->numbers->money($b->amount);
        $remaining = $this->numbers->money($amount - $actual);
        $pct = $amount <= 0.0 ? null : $this->numbers->money(($actual / $amount) * 100);
        $warn = $this->numbers->money($b->warning_threshold_percent);
        $alert = null;
        if ($pct !== null && $pct >= 100) $alert = 'over_limit';
        elseif ($pct !== null && $pct >= $warn) $alert = 'near_limit';
        return [
            'id_finance_budget' => $b->id_finance_budget,
            'period_month' => $b->period_month,
            'category_id' => $b->category_id,
            'category_name' => $b->category_name,
            'amount' => $amount,
            'actual' => $actual,
            'remaining' => $remaining,
            'usage_percent' => $pct,
            'warning_threshold_percent' => $warn,
            'alert' => $alert,
            'status' => $b->status,
            'notes' => $b->notes,
            'updated_by_name' => $b->updated_by_name,
            'updated_at' => optional($b->updated_at)->toDateTimeString(),
            'revisions' => $b->relationLoaded('revisions') ? $b->revisions->sortByDesc('occurred_at')->values()->map(fn($r)=>[
                'action'=>$r->action,'before_amount'=>$r->before_amount,'after_amount'=>$r->after_amount,'reason'=>$r->reason,'actor_name'=>$r->actor_name,'occurred_at'=>optional($r->occurred_at)->toDateTimeString(),
            ])->all() : [],
        ];
    }

    public function actualFor(string $periodMonth, string $categoryName, ?int $categoryId = null): float
    {
        [$from, $to] = $this->monthRange($periodMonth);
        $q = Pengeluaran::query()
            ->where('status_pengeluaran', 'berlaku')->whereNull('void_at')
            ->whereDate('tanggal', '>=', $from)->whereDate('tanggal', '<=', $to);
        $q->where(function ($qq) use ($categoryName, $categoryId) {
            if ($categoryId) $qq->where('kategori_id', $categoryId);
            else $qq->where('kategori', $categoryName);
        });
        return $this->numbers->money($q->sum('jumlah'));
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

    private function revision(FinanceBudget $b, string $action, $beforeAmount, $afterAmount, $beforeWarn, $afterWarn, ?string $reason, User $actor, $now): void
    {
        FinanceBudgetRevision::create([
            'finance_budget_id'=>$b->id_finance_budget,'action'=>$action,
            'before_amount'=>$beforeAmount,'after_amount'=>$afterAmount,
            'before_warning_threshold_percent'=>$beforeWarn,'after_warning_threshold_percent'=>$afterWarn,
            'reason'=>$reason ?: null,'before_snapshot'=>null,'after_snapshot'=>$b->toArray(),
            'actor_id'=>$actor->id,'actor_name'=>$actor->name,'occurred_at'=>$now,
        ]);
    }
}
