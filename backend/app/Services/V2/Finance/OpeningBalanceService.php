<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\CashAccount;
use App\Models\V2\CashAccountOpeningBalance;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OpeningBalanceService
{
    public function __construct(
        private readonly BiAuditService $audit,
        private readonly BiAccessService $access,
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
    ) {
    }

    /**
     * Read-only listing of historical saldo-awal records (never mutates).
     *
     * @return array{items: list<array<string, mixed>>}
     */
    public function list(?string $cashAccountId = null, ?string $status = null): array
    {
        $query = CashAccountOpeningBalance::query()->with('account')->orderByDesc('recorded_at')->orderByDesc('id_opening_balance');

        if ($cashAccountId !== null && $cashAccountId !== '') {
            $query->where('cash_account_id', (int) $cashAccountId);
        }
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return ['items' => $query->get()->map(fn (CashAccountOpeningBalance $record) => [
            'id_opening_balance' => $record->id_opening_balance,
            'cash_account_id' => $record->cash_account_id,
            'account_name' => $record->account?->nama_akun,
            'amount' => (float) $record->amount,
            'effective_date' => $record->effective_date?->toDateString(),
            'status' => $record->status,
            'reason' => $record->reason,
            'evidence_ref' => $record->evidence_ref,
            'created_by_name' => $record->created_by_name,
            'recorded_at' => $record->recorded_at?->toDateTimeString(),
        ])->values()->all()];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(CashAccount $account, array $data, User $actor): CashAccountOpeningBalance
    {
        $this->access->ownerOnly($actor);
        $this->access->allow($actor, 'bi.finance.opening_balance.create');

        return DB::transaction(function () use ($account, $data, $actor): CashAccountOpeningBalance {
            $account = CashAccount::query()->whereKey($account->id_cash_account)->lockForUpdate()->firstOrFail();

            $existingActive = CashAccountOpeningBalance::query()
                ->where('cash_account_id', $account->id_cash_account)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if ($existingActive) {
                throw ValidationException::withMessages([
                    'opening_balance' => 'Saldo awal aktif sudah ada. Gunakan koreksi saldo awal untuk mengubahnya.',
                ]);
            }

            $amount = $this->numbers->money($data['amount'] ?? null);
            if (! array_key_exists('amount', $data) || $amount < 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal saldo awal wajib diisi dan tidak boleh negatif.']);
            }

            $effectiveDate = $data['effective_date'] ?? null;
            if (! $effectiveDate) {
                throw ValidationException::withMessages(['effective_date' => 'Tanggal efektif saldo awal wajib diisi.']);
            }

            $record = CashAccountOpeningBalance::create([
                'cash_account_id' => $account->id_cash_account,
                'amount' => $amount,
                'effective_date' => $effectiveDate,
                'status' => 'active',
                'reason' => $data['reason'] ?? null,
                'evidence_ref' => $data['evidence_ref'] ?? null,
                'created_by' => $actor->id,
                'created_by_name' => $actor->name,
                'recorded_at' => $this->clock->nowForDatabase(),
            ]);

            $this->audit->record(
                'cash_account_opening_balance',
                $record->id_opening_balance,
                'create',
                $actor,
                $data['reason'] ?? null,
                [],
                $record->toArray()
            );

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function correct(CashAccountOpeningBalance $openingBalance, array $data, User $actor): CashAccountOpeningBalance
    {
        $this->access->ownerOnly($actor);
        $this->access->allow($actor, 'bi.finance.opening_balance.correct');

        return DB::transaction(function () use ($openingBalance, $data, $actor): CashAccountOpeningBalance {
            $current = CashAccountOpeningBalance::query()
                ->whereKey($openingBalance->id_opening_balance)
                ->lockForUpdate()
                ->firstOrFail();

            if ($current->status !== 'active') {
                throw ValidationException::withMessages(['opening_balance' => 'Hanya saldo awal aktif yang dapat dikoreksi.']);
            }

            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages(['reason' => 'Alasan koreksi saldo awal wajib diisi.']);
            }

            $amount = $this->numbers->money($data['amount'] ?? null);
            if (! array_key_exists('amount', $data) || $amount < 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal koreksi saldo awal wajib diisi dan tidak boleh negatif.']);
            }

            $effectiveDate = $data['effective_date'] ?? $current->effective_date?->toDateString();
            if (! $effectiveDate) {
                throw ValidationException::withMessages(['effective_date' => 'Tanggal efektif saldo awal wajib diisi.']);
            }

            $before = $current->toArray();
            $current->status = 'corrected';
            $current->save();

            $replacement = CashAccountOpeningBalance::create([
                'cash_account_id' => $current->cash_account_id,
                'amount' => $amount,
                'effective_date' => $effectiveDate,
                'status' => 'active',
                'corrected_from_id' => $current->id_opening_balance,
                'reason' => $reason,
                'evidence_ref' => $data['evidence_ref'] ?? $current->evidence_ref,
                'created_by' => $actor->id,
                'created_by_name' => $actor->name,
                'recorded_at' => $this->clock->nowForDatabase(),
            ]);

            $current->superseded_by_id = $replacement->id_opening_balance;
            $current->save();

            $this->audit->record(
                'cash_account_opening_balance',
                $replacement->id_opening_balance,
                'correct',
                $actor,
                $reason,
                $before,
                $replacement->toArray()
            );

            return $replacement;
        });
    }
}
