<?php

namespace App\Services\V2\Finance;

use App\Models\Pengeluaran;
use App\Models\User;
use App\Models\V2\CashAccount;
use App\Models\V2\ExpensePayment;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ExpensePaymentService
{
    public function __construct(
        private readonly CashLedgerService $ledger,
        private readonly BiAuditService $audit,
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAccessService $access,
        private readonly FinanceExpenseApprovalService $approvals,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(Pengeluaran $expense, array $data, User $actor): ExpensePayment
    {
        $this->access->allow($actor, 'bi.finance.expense_payment.manage');

        return DB::transaction(function () use ($expense, $data, $actor): ExpensePayment {
            $expense = Pengeluaran::query()->whereKey($expense->id_pengeluaran)->lockForUpdate()->firstOrFail();

            if ($expense->void_at !== null) {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran yang di-void tidak dapat dibayar.']);
            }
            if ((string) $expense->status_pengeluaran === 'dibatalkan') {
                throw ValidationException::withMessages(['expense' => 'Pengeluaran yang dibatalkan tidak dapat dibayar.']);
            }
            $this->approvals->assertPayable($expense);

            $amount = $this->numbers->money($data['amount'] ?? 0);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal pembayaran harus lebih dari nol.']);
            }

            $paidAt = $data['paid_at'] ?? null;
            if (! $paidAt) {
                throw ValidationException::withMessages(['paid_at' => 'Tanggal pembayaran aktual wajib diisi.']);
            }

            $idempotencyKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
            if ($idempotencyKey === '') {
                $idempotencyKey = null;
            }
            if ($idempotencyKey !== null) {
                $existing = ExpensePayment::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertIdempotentMatch($existing, $expense, $data, $amount);
                    return $existing->load(['expense', 'cashAccount', 'ledgerEntry']);
                }
            }

            $account = CashAccount::query()->whereKey((int) ($data['cash_account_id'] ?? 0))->lockForUpdate()->first();
            if (! $account) {
                throw ValidationException::withMessages(['cash_account_id' => 'Akun kas tidak ditemukan.']);
            }
            if (! $account->is_active) {
                throw ValidationException::withMessages(['cash_account_id' => 'Akun kas tidak aktif.']);
            }

            $total = $this->numbers->money($expense->jumlah);
            $alreadyPaid = $this->numbers->money($expense->paid_amount ?? 0);
            $remaining = $this->numbers->money(max(0, $total - $alreadyPaid));
            if ($amount > $remaining) {
                throw ValidationException::withMessages(['amount' => 'Nominal pembayaran melebihi sisa kewajiban pengeluaran.']);
            }

            $payment = ExpensePayment::create([
                'id_pengeluaran' => $expense->id_pengeluaran,
                'cash_account_id' => $account->id_cash_account,
                'amount' => $amount,
                'paid_at' => $paidAt,
                'payment_method' => $data['payment_method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'evidence' => $data['evidence'] ?? null,
                'note' => $data['note'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'status' => 'posted',
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
            ]);

            $entry = $this->ledger->post([
                'cash_account_id' => $account->id_cash_account,
                'direction' => 'out',
                'entry_type' => 'external_out',
                'source_type' => 'expense_payment',
                'source_id' => $payment->id_expense_payment,
                'source_ref' => $expense->kode_pengeluaran,
                'amount' => $amount,
                'occurred_at' => $paidAt,
                'idempotency_key' => $idempotencyKey ? $idempotencyKey . ':ledger' : null,
                'description' => $data['note'] ?? ('Pembayaran pengeluaran ' . $expense->kode_pengeluaran),
                'metadata' => [
                    'expense_id' => $expense->id_pengeluaran,
                    'expense_code' => $expense->kode_pengeluaran,
                ],
            ], $actor);

            $payment->ledger_entry_id = $entry->id_ledger_entry;
            $payment->save();

            $beforeExpense = $expense->toArray();
            $newPaid = $this->numbers->money($alreadyPaid + $amount);
            $expense->paid_amount = $newPaid;
            $expense->last_payment_at = $paidAt;
            $expense->paid_at = $expense->paid_at ?: $paidAt; // first actual verified payment date
            $expense->payment_verified = true;
            $expense->payment_verified_at = $this->clock->nowForDatabase();
            $expense->payment_verified_by = $actor->id;
            $expense->payment_evidence = $data['evidence'] ?? $expense->payment_evidence;
            $expense->payment_status = $newPaid + 0.0001 >= $total ? 'paid' : 'partial';
            $expense->save();

            $this->audit->record('expense_payment', $payment->id_expense_payment, 'create', $actor, $data['note'] ?? null, [], $payment->fresh()->toArray());
            $this->audit->record('pengeluaran', $expense->id_pengeluaran, 'payment_recorded', $actor, $data['note'] ?? null, $beforeExpense, $expense->fresh()->toArray());

            return $payment->fresh(['expense', 'cashAccount', 'ledgerEntry']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertIdempotentMatch(ExpensePayment $existing, Pengeluaran $expense, array $data, float $amount): void
    {
        $same = (int) $existing->id_pengeluaran === (int) $expense->id_pengeluaran
            && (int) ($existing->cash_account_id ?? 0) === (int) ($data['cash_account_id'] ?? 0)
            && $this->numbers->money($existing->amount) === $amount;
        if (! $same) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key sudah digunakan untuk pembayaran pengeluaran yang berbeda.']);
        }
    }
}
