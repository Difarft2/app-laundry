<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\CashAccount;
use App\Models\V2\CashTransfer;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CashTransferService
{
    public function __construct(
        private readonly CashLedgerService $ledger,
        private readonly BiAuditService $audit,
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAccessService $access,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function transfer(array $data, User $actor): CashTransfer
    {
        $this->access->allow($actor, 'bi.finance.transfer.create');

        return DB::transaction(function () use ($data, $actor): CashTransfer {
            $fromId = (int) ($data['from_account_id'] ?? 0);
            $toId = (int) ($data['to_account_id'] ?? 0);
            if ($fromId <= 0 || $toId <= 0) {
                throw ValidationException::withMessages(['transfer' => 'Akun sumber dan tujuan wajib diisi.']);
            }
            if ($fromId === $toId) {
                throw ValidationException::withMessages(['to_account_id' => 'Akun sumber dan tujuan tidak boleh sama.']);
            }

            $amount = $this->numbers->money($data['amount'] ?? 0);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal transfer harus lebih dari nol.']);
            }

            $idempotencyKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
            if ($idempotencyKey === '') {
                $idempotencyKey = null;
            }
            if ($idempotencyKey !== null) {
                $existing = CashTransfer::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertIdempotentMatch($existing, $fromId, $toId, $amount);
                    return $existing->load(['fromAccount', 'toAccount', 'ledgerEntries']);
                }
            }

            // Lock accounts in deterministic order to avoid deadlocks.
            $ids = [$fromId, $toId];
            sort($ids);
            $accounts = CashAccount::query()->whereIn('id_cash_account', $ids)->lockForUpdate()->get()->keyBy('id_cash_account');
            $from = $accounts->get($fromId);
            $to = $accounts->get($toId);
            if (! $from || ! $to) {
                throw ValidationException::withMessages(['transfer' => 'Akun sumber atau tujuan tidak ditemukan.']);
            }
            if (! $from->is_active) {
                throw ValidationException::withMessages(['from_account_id' => 'Akun sumber tidak aktif.']);
            }
            if (! $to->is_active) {
                throw ValidationException::withMessages(['to_account_id' => 'Akun tujuan tidak aktif.']);
            }

            $occurredAt = $data['occurred_at'] ?? $this->clock->nowForDatabase();
            $transfer = CashTransfer::create([
                'kode_transfer' => $this->generateCode(),
                'from_account_id' => $fromId,
                'to_account_id' => $toId,
                'amount' => $amount,
                'occurred_at' => $occurredAt,
                'description' => $data['description'] ?? null,
                'reference' => $data['reference'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'status' => 'posted',
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
            ]);

            $out = $this->ledger->post([
                'cash_account_id' => $fromId,
                'direction' => 'out',
                'entry_type' => 'transfer_out',
                'source_type' => 'cash_transfer',
                'source_id' => $transfer->id_transfer,
                'source_ref' => $transfer->kode_transfer,
                'amount' => $amount,
                'occurred_at' => $occurredAt,
                'counterparty_account_id' => $toId,
                'transfer_id' => $transfer->id_transfer,
                'idempotency_key' => $idempotencyKey ? $idempotencyKey . ':out' : null,
                'description' => $data['description'] ?? 'Transfer keluar antar akun kas',
                'metadata' => ['counterparty_account_id' => $toId],
                'reason' => $data['reason'] ?? null,
            ], $actor);

            $in = $this->ledger->post([
                'cash_account_id' => $toId,
                'direction' => 'in',
                'entry_type' => 'transfer_in',
                'source_type' => 'cash_transfer',
                'source_id' => $transfer->id_transfer,
                'source_ref' => $transfer->kode_transfer,
                'amount' => $amount,
                'occurred_at' => $occurredAt,
                'counterparty_account_id' => $fromId,
                'transfer_id' => $transfer->id_transfer,
                'idempotency_key' => $idempotencyKey ? $idempotencyKey . ':in' : null,
                'description' => $data['description'] ?? 'Transfer masuk antar akun kas',
                'metadata' => ['counterparty_account_id' => $fromId],
                'reason' => $data['reason'] ?? null,
            ], $actor);

            $transfer->out_ledger_entry_id = $out->id_ledger_entry;
            $transfer->in_ledger_entry_id = $in->id_ledger_entry;
            $transfer->save();

            $this->audit->record('cash_transfer', $transfer->id_transfer, 'create', $actor, $data['reason'] ?? null, [], $transfer->fresh()->toArray());

            return $transfer->fresh(['fromAccount', 'toAccount', 'ledgerEntries']);
        });
    }

    private function assertIdempotentMatch(CashTransfer $existing, int $fromId, int $toId, float $amount): void
    {
        $same = (int) $existing->from_account_id === $fromId
            && (int) $existing->to_account_id === $toId
            && $this->numbers->money($existing->amount) === $amount;
        if (! $same) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key sudah digunakan untuk transfer yang berbeda.']);
        }
    }

    private function generateCode(): string
    {
        do {
            $code = 'TRF-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        } while (CashTransfer::where('kode_transfer', $code)->exists());

        return $code;
    }
}
