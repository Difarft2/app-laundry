<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\CashAccount;
use App\Models\V2\CashLedgerEntry;
use App\Models\V2\FinanceReconciliation;
use App\Models\V2\FinanceReconciliationEvent;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceReconciliationService
{
    public function __construct(private readonly BiClock $clock, private readonly BiNumberService $numbers, private readonly BiAuditService $audit, private readonly CashLedgerService $ledger) {}

    /** @return array<string,mixed> */
    public function list(array $filters = []): array
    {
        $q = FinanceReconciliation::query()->with('account:id_cash_account,nama_akun,tipe_akun');
        if (!empty($filters['cash_account_id'])) $q->where('cash_account_id', (int)$filters['cash_account_id']);
        if (!empty($filters['scope'])) $q->where('scope', $filters['scope']);
        if (!empty($filters['status'])) $q->where('status', $filters['status']);
        $items = $q->orderByDesc('period_end')->orderByDesc('id_finance_reconciliation')->limit(100)->get();
        return ['items' => $items->map(fn($r)=>$this->serialize($r))->values()->all()];
    }

    /** @param array<string,mixed> $data */
    public function create(array $data, User $actor): FinanceReconciliation
    {
        return DB::transaction(function () use ($data, $actor): FinanceReconciliation {
            $scope = (string)($data['scope'] ?? 'ad_hoc');
            if (!in_array($scope, ['cash_daily','bank_weekly','ewallet_weekly','overall_monthly','ad_hoc'], true)) {
                throw ValidationException::withMessages(['scope' => 'Scope rekonsiliasi tidak valid.']);
            }
            $periodStart = $this->date((string)($data['period_start'] ?? ''), 'period_start');
            $periodEnd = $this->date((string)($data['period_end'] ?? ''), 'period_end');
            if ($periodEnd < $periodStart) throw ValidationException::withMessages(['period_end' => 'Tanggal akhir harus >= tanggal awal.']);

            $accountId = isset($data['cash_account_id']) && $data['cash_account_id'] !== '' ? (int)$data['cash_account_id'] : null;
            $account = null;
            if ($accountId) {
                $account = CashAccount::query()->whereKey($accountId)->first();
                if (!$account) throw ValidationException::withMessages(['cash_account_id' => 'Akun kas tidak ditemukan.']);
            }

            $system = $this->systemBalanceAsOf($accountId, $periodEnd);
            $actual = $this->numbers->money($data['actual_balance'] ?? 0);
            $diff = $this->numbers->money($actual - $system);

            $rec = FinanceReconciliation::create([
                'cash_account_id' => $accountId, 'scope' => $scope,
                'period_start' => $periodStart, 'period_end' => $periodEnd,
                'system_balance' => $system, 'actual_balance' => $actual, 'difference_amount' => $diff,
                'status' => 'open', 'reason' => $data['reason'] ?? null, 'notes' => $data['notes'] ?? null,
                'evidence_ref' => $data['evidence_ref'] ?? null,
                'created_by' => $actor->id, 'created_by_name' => $actor->name,
            ]);
            $this->event($rec, 'created', null, 'open', $data['reason'] ?? null, $actor, ['system_balance'=>$system,'actual_balance'=>$actual,'difference'=>$diff]);
            $this->audit->record('finance_reconciliation', $rec->id_finance_reconciliation, 'create', $actor, $data['reason'] ?? null, [], $rec->toArray());
            return $rec->load('account');
        });
    }

    /** @param array<string,mixed> $data */
    public function updateStatus(FinanceReconciliation $rec, array $data, User $actor): FinanceReconciliation
    {
        return DB::transaction(function () use ($rec, $data, $actor): FinanceReconciliation {
            $rec = FinanceReconciliation::query()->whereKey($rec->id_finance_reconciliation)->lockForUpdate()->firstOrFail();
            $to = (string)($data['status'] ?? '');
            $allowed = ['open','investigated','resolved','acknowledged'];
            if (!in_array($to, $allowed, true)) throw ValidationException::withMessages(['status' => 'Status rekonsiliasi tidak valid.']);
            $before = $rec->toArray();
            $from = $rec->status;
            $rec->status = $to;
            $rec->notes = $data['notes'] ?? $rec->notes;
            $rec->correction_ref = $data['correction_ref'] ?? $rec->correction_ref;
            $rec->reason = $data['reason'] ?? $rec->reason;
            if (in_array($to, ['resolved','acknowledged'], true)) {
                $rec->resolved_by = $actor->id; $rec->resolved_by_name = $actor->name; $rec->resolved_at = $this->clock->now();
            }
            $rec->save();
            $this->event($rec, 'status_change', $from, $to, $data['reason'] ?? null, $actor, ['correction_ref'=>$rec->correction_ref]);
            $this->audit->record('finance_reconciliation', $rec->id_finance_reconciliation, 'status_change', $actor, $data['reason'] ?? null, $before, $rec->fresh()->toArray());
            return $rec->fresh('account');
        });
    }

    public function systemBalanceAsOf(?int $cashAccountId, string $asOfDate): float
    {
        $accounts = CashAccount::query()->when($cashAccountId, fn($q)=>$q->where('id_cash_account', $cashAccountId))->get();
        $total = 0.0;
        foreach ($accounts as $account) {
            $opening = $this->numbers->money($this->ledger->activeOpeningBalanceAmount($account));
            $posted = CashLedgerEntry::query()->where('cash_account_id', $account->id_cash_account)->where('status','posted')
                ->whereDate('occurred_at', '<=', $asOfDate)
                ->selectRaw("COALESCE(SUM(CASE WHEN direction='in' AND entry_type='external_in' THEN amount ELSE 0 END),0) as cash_in")
                ->selectRaw("COALESCE(SUM(CASE WHEN direction='out' AND entry_type='external_out' THEN amount ELSE 0 END),0) as cash_out")
                ->selectRaw("COALESCE(SUM(CASE WHEN direction='in' AND entry_type='transfer_in' THEN amount ELSE 0 END),0) as transfer_in")
                ->selectRaw("COALESCE(SUM(CASE WHEN direction='out' AND entry_type='transfer_out' THEN amount ELSE 0 END),0) as transfer_out")
                ->first();
            $total += $opening + (float)$posted->cash_in - (float)$posted->cash_out + (float)$posted->transfer_in - (float)$posted->transfer_out;
        }
        return $this->numbers->money($total);
    }

    /** @return array<string,mixed> */
    public function serialize(FinanceReconciliation $r): array
    {
        return [
            'id_finance_reconciliation'=>$r->id_finance_reconciliation,
            'cash_account_id'=>$r->cash_account_id,
            'cash_account_name'=>$r->account?->nama_akun,
            'scope'=>$r->scope,'period_start'=>optional($r->period_start)->toDateString(),'period_end'=>optional($r->period_end)->toDateString(),
            'system_balance'=>$this->numbers->money($r->system_balance),'actual_balance'=>$this->numbers->money($r->actual_balance),'difference_amount'=>$this->numbers->money($r->difference_amount),
            'status'=>$r->status,'reason'=>$r->reason,'notes'=>$r->notes,'evidence_ref'=>$r->evidence_ref,'correction_ref'=>$r->correction_ref,
            'created_by_name'=>$r->created_by_name,'resolved_by_name'=>$r->resolved_by_name,'resolved_at'=>optional($r->resolved_at)->toDateTimeString(),'created_at'=>optional($r->created_at)->toDateTimeString(),
        ];
    }

    private function event(FinanceReconciliation $r, string $action, ?string $from, ?string $to, ?string $reason, User $actor, array $meta=[]): void
    {
        FinanceReconciliationEvent::create(['finance_reconciliation_id'=>$r->id_finance_reconciliation,'action'=>$action,'from_status'=>$from,'to_status'=>$to,'reason'=>$reason,'metadata'=>$meta,'actor_id'=>$actor->id,'actor_name'=>$actor->name,'occurred_at'=>$this->clock->now()]);
    }

    private function date(string $value, string $field): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) throw ValidationException::withMessages([$field => 'Tanggal harus format YYYY-MM-DD.']);
        return $value;
    }
}
