<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\CashAccount;
use App\Models\V2\CashLedgerEntry;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CashLedgerService
{
    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAuditService $audit,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(array $data, ?User $actor = null): CashLedgerEntry
    {
        return DB::transaction(function () use ($data, $actor): CashLedgerEntry {
            $account = CashAccount::query()
                ->whereKey((int) $data['cash_account_id'])
                ->lockForUpdate()
                ->first();

            if (! $account) {
                throw ValidationException::withMessages(['cash_account_id' => 'Akun kas tidak ditemukan.']);
            }

            $this->assertAccountUsable($account, (string) ($data['entry_type'] ?? ''));

            $amount = $this->numbers->money($data['amount'] ?? 0);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal mutasi harus lebih dari nol.']);
            }

            $direction = (string) ($data['direction'] ?? '');
            if (! in_array($direction, ['in', 'out'], true)) {
                throw ValidationException::withMessages(['direction' => 'Arah mutasi tidak valid.']);
            }

            $entryType = (string) ($data['entry_type'] ?? '');
            $allowed = ['external_in', 'external_out', 'transfer_in', 'transfer_out'];
            if (! in_array($entryType, $allowed, true)) {
                throw ValidationException::withMessages(['entry_type' => 'Jenis mutasi tidak valid.']);
            }

            $idempotencyKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
            if ($idempotencyKey === '') {
                $idempotencyKey = null;
            }

            if ($idempotencyKey !== null) {
                $existing = CashLedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    $this->assertIdempotentMatch($existing, $data, $amount, $direction, $entryType);
                    return $existing;
                }
            }

            $entry = CashLedgerEntry::create([
                'cash_account_id' => $account->id_cash_account,
                'direction' => $direction,
                'entry_type' => $entryType,
                'source_type' => (string) ($data['source_type'] ?? 'manual'),
                'source_id' => isset($data['source_id']) ? (int) $data['source_id'] : null,
                'source_ref' => $data['source_ref'] ?? null,
                'amount' => $amount,
                'occurred_at' => $data['occurred_at'] ?? $this->clock->nowForDatabase(),
                'finance_category_id' => isset($data['finance_category_id']) ? (int) $data['finance_category_id'] : null,
                'counterparty_account_id' => isset($data['counterparty_account_id']) ? (int) $data['counterparty_account_id'] : null,
                'transfer_id' => isset($data['transfer_id']) ? (int) $data['transfer_id'] : null,
                'idempotency_key' => $idempotencyKey,
                'description' => $data['description'] ?? null,
                'metadata' => $data['metadata'] ?? null,
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?? 'system',
                'status' => 'posted',
            ]);

            $this->audit->record(
                'cash_ledger_entry',
                $entry->id_ledger_entry,
                'post',
                $actor,
                $data['reason'] ?? null,
                [],
                $this->snapshot($entry)
            );

            return $entry;
        });
    }

    public function assertAccountUsable(CashAccount $account, string $entryType): void
    {
        if ($account->is_active) {
            return;
        }

        throw ValidationException::withMessages([
            'cash_account_id' => "Akun kas '{$account->nama_akun}' tidak aktif dan tidak dapat digunakan untuk transaksi baru.",
        ]);
    }

    /**
     * Batalkan mutasi kas yang sudah `posted` tanpa menghapusnya (append-only
     * trail; tidak membuat transaksi kas baru/fiktif). Saldo mengecualikan
     * `void`. Idempotent: hanya `posted` yang diproses.
     *
     * @return list<CashLedgerEntry>
     */
    public function voidSource(string $sourceType, int $sourceId, ?User $actor = null, ?string $reason = null): array
    {
        return DB::transaction(function () use ($sourceType, $sourceId, $actor, $reason): array {
            $entries = CashLedgerEntry::query()
                ->where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->where('status', 'posted')
                ->whereNull('void_at')
                ->orderBy('id_ledger_entry')
                ->lockForUpdate()
                ->get();

            $voided = [];
            $now = $this->clock->nowForDatabase();
            foreach ($entries as $entry) {
                $before = $this->snapshot($entry);
                $entry->status = 'void';
                $entry->void_at = $now;
                $entry->void_by = $actor?->id;
                $entry->void_reason = $reason;
                $entry->save();

                $this->audit->record(
                    'cash_ledger_entry',
                    $entry->id_ledger_entry,
                    'void',
                    $actor,
                    $reason,
                    $before,
                    $this->snapshot($entry)
                );
                $voided[] = $entry;
            }

            return $voided;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertIdempotentMatch(CashLedgerEntry $existing, array $data, float $amount, string $direction, string $entryType): void
    {
        $same = (int) $existing->cash_account_id === (int) $data['cash_account_id']
            && $this->numbers->money($existing->amount) === $amount
            && $existing->direction === $direction
            && $existing->entry_type === $entryType
            && (string) $existing->source_type === (string) ($data['source_type'] ?? 'manual')
            && (int) ($existing->source_id ?? 0) === (int) ($data['source_id'] ?? 0);

        if (! $same) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key sudah digunakan untuk mutasi kas yang berbeda.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(CashLedgerEntry $entry): array
    {
        return [
            'id_ledger_entry' => $entry->id_ledger_entry,
            'cash_account_id' => $entry->cash_account_id,
            'direction' => $entry->direction,
            'entry_type' => $entry->entry_type,
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
            'source_ref' => $entry->source_ref,
            'amount' => $this->numbers->money($entry->amount),
            'occurred_at' => (string) $entry->occurred_at,
            'finance_category_id' => $entry->finance_category_id,
            'counterparty_account_id' => $entry->counterparty_account_id,
            'transfer_id' => $entry->transfer_id,
            'idempotency_key' => $entry->idempotency_key,
            'status' => $entry->status,
        ];
    }

    /**
     * @return array<string, float>
     */
    public function balanceForAccount(CashAccount $account): array
    {
        $opening = $this->activeOpeningBalanceAmount($account);
        $posted = CashLedgerEntry::query()
            ->where('cash_account_id', $account->id_cash_account)
            ->where('status', 'posted')
            ->whereNull('void_at')
            ->selectRaw("COALESCE(SUM(CASE WHEN direction='in' AND entry_type='external_in' THEN amount ELSE 0 END),0) as external_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction='out' AND entry_type='external_out' THEN amount ELSE 0 END),0) as external_out")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction='in' AND entry_type='transfer_in' THEN amount ELSE 0 END),0) as transfer_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN direction='out' AND entry_type='transfer_out' THEN amount ELSE 0 END),0) as transfer_out")
            ->first();

        $externalIn = $this->numbers->money($posted->external_in ?? 0);
        $externalOut = $this->numbers->money($posted->external_out ?? 0);
        $transferIn = $this->numbers->money($posted->transfer_in ?? 0);
        $transferOut = $this->numbers->money($posted->transfer_out ?? 0);
        $ending = $this->numbers->money($opening + $externalIn - $externalOut + $transferIn - $transferOut);

        return [
            'opening_balance' => $opening,
            'external_in' => $externalIn,
            'external_out' => $externalOut,
            'transfer_in' => $transferIn,
            'transfer_out' => $transferOut,
            'ending_balance' => $ending,
        ];
    }

    public function activeOpeningBalanceAmount(CashAccount $account, ?string $asOfDate = null): float
    {
        $query = $account->openingBalances()->where('status', 'active');
        if ($asOfDate !== null && $asOfDate !== '') {
            $query->whereDate('effective_date', '<=', $asOfDate);
        }

        $record = $query
            ->orderByDesc('effective_date')
            ->orderByDesc('id_opening_balance')
            ->first();

        return $this->numbers->money($record?->amount ?? 0);
    }

    public function activeOpeningBalanceRecord(CashAccount $account, ?string $asOfDate = null): ?\App\Models\V2\CashAccountOpeningBalance
    {
        $query = $account->openingBalances()->where('status', 'active');
        if ($asOfDate !== null && $asOfDate !== '') {
            $query->whereDate('effective_date', '<=', $asOfDate);
        }

        return $query
            ->orderByDesc('effective_date')
            ->orderByDesc('id_opening_balance')
            ->first();
    }
}
