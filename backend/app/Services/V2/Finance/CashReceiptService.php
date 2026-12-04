<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\CashAccount;
use App\Models\V2\CashReceipt;
use App\Models\V2\FinanceCategory;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CashReceiptService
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
    public function create(array $data, User $actor): CashReceipt
    {
        $this->access->allow($actor, 'bi.finance.cash_in.create');

        return DB::transaction(function () use ($data, $actor): CashReceipt {
            $amount = $this->numbers->money($data['amount'] ?? 0);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Nominal penerimaan harus lebih dari nol.']);
            }

            $idempotencyKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
            if ($idempotencyKey === '') {
                $idempotencyKey = null;
            }
            if ($idempotencyKey !== null) {
                $existing = CashReceipt::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    $this->assertIdempotentMatch($existing, $data, $amount);
                    return $existing->load(['account', 'category', 'ledgerEntry']);
                }
            }

            $account = CashAccount::query()->whereKey((int) ($data['cash_account_id'] ?? 0))->lockForUpdate()->first();
            if (! $account) {
                throw ValidationException::withMessages(['cash_account_id' => 'Akun kas tidak ditemukan.']);
            }
            if (! $account->is_active) {
                throw ValidationException::withMessages(['cash_account_id' => 'Akun kas tidak aktif.']);
            }

            $category = FinanceCategory::query()->whereKey((int) ($data['finance_category_id'] ?? 0))->first();
            if (! $category || $category->jenis !== 'cash_in' || ! $category->is_active) {
                throw ValidationException::withMessages(['finance_category_id' => 'Kategori kas masuk tidak valid atau tidak aktif.']);
            }

            $receivedAt = $data['received_at'] ?? $this->clock->nowForDatabase();
            $sourceType = (string) ($data['source_type'] ?? 'manual');

            $receipt = CashReceipt::create([
                'kode_receipt' => $this->generateCode(),
                'cash_account_id' => $account->id_cash_account,
                'finance_category_id' => $category->id_finance_category,
                'amount' => $amount,
                'received_at' => $receivedAt,
                'source_type' => $sourceType,
                'source_id' => isset($data['source_id']) ? (int) $data['source_id'] : null,
                'reference' => $data['reference'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'description' => $data['description'] ?? null,
                'metadata' => $data['metadata'] ?? null,
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'status' => 'posted',
            ]);

            $entry = $this->ledger->post([
                'cash_account_id' => $account->id_cash_account,
                'direction' => 'in',
                'entry_type' => 'external_in',
                'source_type' => 'cash_receipt',
                'source_id' => $receipt->id_cash_receipt,
                'source_ref' => $receipt->kode_receipt,
                'amount' => $amount,
                'occurred_at' => $receivedAt,
                'finance_category_id' => $category->id_finance_category,
                'idempotency_key' => $idempotencyKey ? $idempotencyKey . ':ledger' : null,
                'description' => $data['description'] ?? $category->nama_kategori,
                'metadata' => [
                    'cash_receipt_id' => $receipt->id_cash_receipt,
                    'finance_category_code' => $category->kode_kategori,
                ],
            ], $actor);

            $receipt->ledger_entry_id = $entry->id_ledger_entry;
            $receipt->save();

            $fresh = $receipt->fresh(['account', 'category', 'ledgerEntry']);
            $this->audit->record('cash_receipt', $receipt->id_cash_receipt, 'create', $actor, $data['reason'] ?? null, [], $fresh->toArray());

            app(\App\Services\V2\Finance\CustomerAdvanceService::class)->recordFromCashReceipt($fresh, $actor);

            return $fresh;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertIdempotentMatch(CashReceipt $existing, array $data, float $amount): void
    {
        $same = (int) $existing->cash_account_id === (int) ($data['cash_account_id'] ?? 0)
            && (int) $existing->finance_category_id === (int) ($data['finance_category_id'] ?? 0)
            && $this->numbers->money($existing->amount) === $amount;
        if (! $same) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key sudah digunakan untuk penerimaan kas yang berbeda.']);
        }
    }

    private function generateCode(): string
    {
        do {
            $code = 'RCV-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        } while (CashReceipt::where('kode_receipt', $code)->exists());

        return $code;
    }
}
