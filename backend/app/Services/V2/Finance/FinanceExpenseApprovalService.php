<?php

namespace App\Services\V2\Finance;

use App\Models\Pengeluaran;
use App\Models\User;
use App\Models\V2\FinanceExpenseApproval;
use App\Models\V2\FinanceExpenseApprovalEvent;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceExpenseApprovalService
{
    // MVP defaults; can be moved to config/settings later.
    private const THRESHOLD_AMOUNT = 500000.0;
    private const SENSITIVE_CATEGORIES = ['aset', 'asset', 'perbaikan', 'maintenance', 'renovasi', 'inventaris'];

    public function __construct(private readonly BiClock $clock, private readonly BiNumberService $numbers, private readonly BiAuditService $audit) {}

    /** @return array<string,mixed> */
    public function list(array $filters = []): array
    {
        $q = FinanceExpenseApproval::query()->with('expense:id_pengeluaran,kode_pengeluaran,deskripsi,kategori,jumlah,status_pengeluaran,approval_status');
        if (!empty($filters['status'])) $q->where('status', $filters['status']);
        $items = $q->orderByDesc('requested_at')->orderByDesc('id_finance_expense_approval')->limit(200)->get();
        return ['items' => $items->map(fn($a)=>$this->serialize($a))->values()->all()];
    }

    /** @param array<string,mixed> $data */
    public function submit(Pengeluaran $expense, array $data, User $actor): FinanceExpenseApproval
    {
        return DB::transaction(function () use ($expense, $data, $actor): FinanceExpenseApproval {
            $expense = Pengeluaran::query()->whereKey($expense->id_pengeluaran)->lockForUpdate()->firstOrFail();
            if ($expense->void_at !== null || (string)$expense->status_pengeluaran === 'dibatalkan') {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran yang void/dibatalkan tidak dapat diajukan persetujuan.']);
            }
            $eval = $this->evaluate($expense);
            $reason = trim((string)($data['reason'] ?? ''));
            $evidence = $data['evidence_ref'] ?? $expense->bukti_biaya ?? null;

            $approval = FinanceExpenseApproval::query()->where('id_pengeluaran', $expense->id_pengeluaran)->lockForUpdate()->first();
            $now = $this->clock->now();
            if (!$approval) {
                $approval = FinanceExpenseApproval::create([
                    'id_pengeluaran' => $expense->id_pengeluaran,
                    'status' => 'pending',
                    'amount' => $this->numbers->money($expense->jumlah),
                    'category_name' => $expense->kategori,
                    'is_sensitive_category' => $eval['is_sensitive_category'],
                    'threshold_amount' => $eval['threshold_amount'],
                    'threshold_reason' => $eval['threshold_reason'],
                    'requested_by' => $actor->id,
                    'requested_by_name' => $actor->name,
                    'requested_at' => $now,
                    'evidence_ref' => $evidence,
                    'metadata' => ['notification' => 'submitted'],
                ]);
            } else {
                if (in_array($approval->status, ['approved'], true)) {
                    throw ValidationException::withMessages(['status' => 'Pengeluaran sudah disetujui.']);
                }
                $approval->fill([
                    'status' => 'pending',
                    'amount' => $this->numbers->money($expense->jumlah),
                    'category_name' => $expense->kategori,
                    'is_sensitive_category' => $eval['is_sensitive_category'],
                    'threshold_amount' => $eval['threshold_amount'],
                    'threshold_reason' => $eval['threshold_reason'],
                    'requested_by' => $actor->id,
                    'requested_by_name' => $actor->name,
                    'requested_at' => $now,
                    'decided_by' => null, 'decided_by_name' => null, 'decided_at' => null,
                    'decision_reason' => null,
                    'evidence_ref' => $evidence,
                    'metadata' => array_merge($approval->metadata ?? [], ['notification' => 'resubmitted']),
                ])->save();
            }

            $beforeExpense = $expense->toArray();
            $expense->approval_required = true;
            $expense->approval_status = 'pending';
            $expense->approved_at = null;
            $expense->approved_by = null;
            $expense->save();

            $this->event($approval, 'submitted', $beforeExpense['approval_status'] ?? null, 'pending', $reason ?: 'Pengajuan persetujuan pengeluaran', $actor);
            $this->audit->record('finance_expense_approval', $approval->id_finance_expense_approval, 'submit', $actor, $reason, [], $approval->fresh()->toArray());
            $this->audit->record('pengeluaran', $expense->id_pengeluaran, 'approval_submitted', $actor, $reason, $beforeExpense, $expense->fresh()->toArray());
            return $approval->fresh('expense');
        });
    }

    /** @param array<string,mixed> $data */
    public function decide(FinanceExpenseApproval $approval, string $decision, array $data, User $actor): FinanceExpenseApproval
    {
        return DB::transaction(function () use ($approval, $decision, $data, $actor): FinanceExpenseApproval {
            $approval = FinanceExpenseApproval::query()->with('expense')->whereKey($approval->id_finance_expense_approval)->lockForUpdate()->firstOrFail();
            $expense = Pengeluaran::query()->whereKey($approval->id_pengeluaran)->lockForUpdate()->firstOrFail();
            $decision = strtolower(trim($decision));
            if (!in_array($decision, ['approved','rejected','revision_requested'], true)) {
                throw ValidationException::withMessages(['decision' => 'Keputusan tidak valid.']);
            }
            if ($approval->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Hanya pengajuan pending yang dapat diputuskan.']);
            }
            if ((int)$approval->requested_by === (int)$actor->id && !$actor->hasRole('owner')) {
                throw ValidationException::withMessages(['actor' => 'Admin tidak boleh menyetujui/memutuskan pengajuannya sendiri.']);
            }
            $reason = trim((string)($data['reason'] ?? ''));
            if ($decision !== 'approved' && $reason === '') {
                throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi untuk penolakan atau permintaan revisi.']);
            }

            $beforeApproval = $approval->toArray();
            $beforeExpense = $expense->toArray();
            $now = $this->clock->now();
            $approval->status = $decision;
            $approval->decided_by = $actor->id;
            $approval->decided_by_name = $actor->name;
            $approval->decided_at = $now;
            $approval->decision_reason = $reason ?: null;
            $approval->metadata = array_merge($approval->metadata ?? [], ['notification' => $decision]);
            $approval->save();

            $expense->approval_required = true;
            $expense->approval_status = $decision;
            $expense->approved_at = $decision === 'approved' ? $now : null;
            $expense->approved_by = $decision === 'approved' ? $actor->id : null;
            $expense->save();

            $this->event($approval, $decision, 'pending', $decision, $reason ?: null, $actor);
            $this->audit->record('finance_expense_approval', $approval->id_finance_expense_approval, $decision, $actor, $reason ?: null, $beforeApproval, $approval->fresh()->toArray());
            $this->audit->record('pengeluaran', $expense->id_pengeluaran, 'approval_' . $decision, $actor, $reason ?: null, $beforeExpense, $expense->fresh()->toArray());
            return $approval->fresh('expense');
        });
    }

    /** @return array<string,mixed> */
    public function evaluate(Pengeluaran $expense): array
    {
        $amount = $this->numbers->money($expense->jumlah);
        $category = strtolower(trim((string)$expense->kategori));
        $isSensitive = false;
        foreach (self::SENSITIVE_CATEGORIES as $kw) {
            if ($category !== '' && str_contains($category, $kw)) { $isSensitive = true; break; }
        }
        $isOverThreshold = $amount >= self::THRESHOLD_AMOUNT;
        $required = $isOverThreshold || $isSensitive;
        $reasons = [];
        if ($isOverThreshold) $reasons[] = 'Nominal >= ambang persetujuan';
        if ($isSensitive) $reasons[] = 'Kategori sensitif';
        return [
            'required' => $required,
            'is_sensitive_category' => $isSensitive,
            'threshold_amount' => self::THRESHOLD_AMOUNT,
            'threshold_reason' => $reasons ? implode('; ', $reasons) : null,
        ];
    }

    public function assertPayable(Pengeluaran $expense): void
    {
        $approval = FinanceExpenseApproval::query()->where('id_pengeluaran', $expense->id_pengeluaran)->first();
        $eval = $this->evaluate($expense);
        $required = $approval ? true : $eval['required'];
        if ($required) {
            if (!$approval) {
                throw ValidationException::withMessages(['approval' => 'Pengeluaran ini memerlukan persetujuan sebelum pembayaran.']);
            }
            if ($approval->status !== 'approved') {
                throw ValidationException::withMessages(['approval' => 'Pengeluaran belum disetujui. Status persetujuan: ' . $approval->status]);
            }
        }
    }

    /** @return array<string,mixed> */
    public function serialize(FinanceExpenseApproval $a): array
    {
        return [
            'id_finance_expense_approval'=>$a->id_finance_expense_approval,
            'id_pengeluaran'=>$a->id_pengeluaran,
            'kode_pengeluaran'=>$a->expense?->kode_pengeluaran,
            'deskripsi'=>$a->expense?->deskripsi,
            'kategori'=>$a->category_name,
            'amount'=>$this->numbers->money($a->amount),
            'status'=>$a->status,
            'is_sensitive_category'=>(bool)$a->is_sensitive_category,
            'threshold_amount'=>$a->threshold_amount ? $this->numbers->money($a->threshold_amount) : null,
            'threshold_reason'=>$a->threshold_reason,
            'requested_by_name'=>$a->requested_by_name,
            'requested_at'=>optional($a->requested_at)->toDateTimeString(),
            'decided_by_name'=>$a->decided_by_name,
            'decided_at'=>optional($a->decided_at)->toDateTimeString(),
            'decision_reason'=>$a->decision_reason,
            'evidence_ref'=>$a->evidence_ref,
        ];
    }

    private function event(FinanceExpenseApproval $a, string $action, ?string $from, ?string $to, ?string $reason, User $actor): void
    {
        FinanceExpenseApprovalEvent::create(['finance_expense_approval_id'=>$a->id_finance_expense_approval,'action'=>$action,'from_status'=>$from,'to_status'=>$to,'reason'=>$reason,'metadata'=>['notification'=>$action],'actor_id'=>$actor->id,'actor_name'=>$actor->name,'occurred_at'=>$this->clock->now()]);
    }
}
