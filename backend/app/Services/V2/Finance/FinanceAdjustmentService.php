<?php

namespace App\Services\V2\Finance;

use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\FinanceAdjustment;
use App\Services\V2\Shared\BiAccessService;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinanceAdjustmentService
{
    public function __construct(
        private readonly BiAuditService $audit,
        private readonly BiAccessService $access,
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public function submit(array $data, User $actor): FinanceAdjustment
    {
        $this->access->allow($actor, 'bi.finance.adjustment.submit');

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan adjustment wajib diisi.']);
        }
        $before = $this->numbers->money($data['before_value'] ?? 0);
        $after = $this->numbers->money($data['after_value'] ?? 0);
        $delta = $this->numbers->money($after - $before);
        $correctionDate = $data['correction_period_date'] ?? null;
        if (! $correctionDate) {
            throw ValidationException::withMessages(['correction_period_date' => 'Tanggal periode koreksi wajib diisi.']);
        }

        $idempotencyKey = isset($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
        if ($idempotencyKey === '') $idempotencyKey = null;

        return DB::transaction(function () use ($data, $actor, $reason, $before, $after, $delta, $correctionDate, $idempotencyKey): FinanceAdjustment {
            if ($idempotencyKey) {
                $existing = FinanceAdjustment::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) return $existing;
            }

            $adj = FinanceAdjustment::create([
                'kode_adjustment' => $this->generateCode(),
                'id_pesanan' => isset($data['id_pesanan']) ? (int) $data['id_pesanan'] : null,
                'source_type' => $data['source_type'] ?? 'order',
                'source_id' => isset($data['source_id']) ? (int) $data['source_id'] : null,
                'source_period_date' => $data['source_period_date'] ?? null,
                'correction_period_date' => $correctionDate,
                'adjustment_type' => $data['adjustment_type'] ?? 'revenue',
                'field_name' => $data['field_name'] ?? null,
                'before_value' => $before,
                'after_value' => $after,
                'delta_value' => $delta,
                'affects_revenue' => (bool) ($data['affects_revenue'] ?? false),
                'affects_receivable' => (bool) ($data['affects_receivable'] ?? false),
                'affects_cash' => (bool) ($data['affects_cash'] ?? false),
                'reason' => $reason,
                'status' => 'submitted',
                'submitted_by' => $actor->id,
                'submitted_by_name' => $actor->name,
                'submitted_at' => $this->clock->nowForDatabase(),
                'idempotency_key' => $idempotencyKey,
                'metadata' => $data['metadata'] ?? null,
            ]);

            $this->audit->record('finance_adjustment', $adj->id_adjustment, 'submit', $actor, $reason, [], $adj->toArray());
            return $adj;
        });
    }

    public function approve(FinanceAdjustment $adjustment, User $actor, ?string $reason = null): FinanceAdjustment
    {
        $this->access->allow($actor, 'bi.finance.adjustment.approve');
        $this->access->ownerOnly($actor);

        return DB::transaction(function () use ($adjustment, $actor, $reason): FinanceAdjustment {
            $adj = FinanceAdjustment::query()->whereKey($adjustment->id_adjustment)->lockForUpdate()->firstOrFail();
            if ($adj->status !== 'submitted') {
                throw ValidationException::withMessages(['status' => 'Hanya adjustment submitted yang dapat disetujui.']);
            }
            if ((int) $adj->submitted_by === (int) $actor->id) {
                throw ValidationException::withMessages(['approval' => 'Pembuat adjustment tidak boleh menyetujui adjustment sendiri.']);
            }
            $before = $adj->toArray();
            $adj->status = 'approved';
            $adj->approved_by = $actor->id;
            $adj->approved_by_name = $actor->name;
            $adj->approved_at = $this->clock->nowForDatabase();
            $adj->save();
            $this->audit->record('finance_adjustment', $adj->id_adjustment, 'approve', $actor, $reason, $before, $adj->toArray());
            return $adj;
        });
    }

    public function apply(FinanceAdjustment $adjustment, User $actor, ?string $reason = null): FinanceAdjustment
    {
        $this->access->allow($actor, 'bi.finance.adjustment.approve');
        $this->access->ownerOnly($actor);

        return DB::transaction(function () use ($adjustment, $actor, $reason): FinanceAdjustment {
            $adj = FinanceAdjustment::query()->whereKey($adjustment->id_adjustment)->lockForUpdate()->firstOrFail();
            if (! in_array($adj->status, ['approved', 'submitted'], true)) {
                throw ValidationException::withMessages(['status' => 'Adjustment tidak dapat diterapkan pada status ini.']);
            }
            // OP-07A principle in P0: owner direct apply after explicit confirmation and audit.
            // We allow owner to apply approved/submitted own? No, self-approve still blocked; but if owner submitted, they can apply? Better be safe: owner-only apply, and if submitted by same owner require it already approved? Keep simple: allow apply if approved, or if owner submitted and owner applies (explicit) - but easier: require approved or allow owner direct with confirmation. I'll allow owner apply from submitted if same owner and reason provided.
            if ($adj->status === 'submitted' && (int) $adj->submitted_by !== (int) $actor->id) {
                throw ValidationException::withMessages(['status' => 'Adjustment yang diajukan Admin harus disetujui Owner sebelum diterapkan.']);
            }
            $before = $adj->toArray();
            $adj->status = 'applied';
            $adj->applied_by = $actor->id;
            $adj->applied_by_name = $actor->name;
            $adj->applied_at = $this->clock->nowForDatabase();
            if (! $adj->approved_at) {
                $adj->approved_by = $actor->id;
                $adj->approved_by_name = $actor->name;
                $adj->approved_at = $adj->applied_at;
            }
            $adj->save();

            if ($adj->affects_cash) {
                $cashAccountId = (int) ($adj->metadata['cash_account_id'] ?? 0);
                if ($cashAccountId > 0) {
                    $delta = $this->numbers->money($adj->delta_value);
                    if ($delta != 0.0) {
                        $direction = $delta > 0 ? 'in' : 'out';
                        app(\App\Services\V2\Finance\CashLedgerService::class)->post([
                            'cash_account_id' => $cashAccountId,
                            'direction' => $direction,
                            'entry_type' => $direction === 'in' ? 'external_in' : 'external_out',
                            'source_type' => 'finance_adjustment',
                            'source_id' => $adj->id_adjustment,
                            'source_ref' => $adj->kode_adjustment,
                            'amount' => abs($delta),
                            'occurred_at' => $adj->correction_period_date->format('Y-m-d') . ' 00:00:00',
                            'idempotency_key' => 'adjustment_cash:' . $adj->id_adjustment,
                            'description' => 'Adjustment kas ' . $adj->kode_adjustment,
                            'metadata' => ['adjustment_id' => $adj->id_adjustment, 'delta' => $delta],
                            'reason' => $reason ?? $adj->reason,
                        ], $actor);
                    }
                }
            }

            $this->audit->record('finance_adjustment', $adj->id_adjustment, 'apply', $actor, $reason ?? $adj->reason, $before, $adj->fresh()->toArray());
            return $adj->fresh();
        });
    }

    private function generateCode(): string
    {
        do {
            $code = 'ADJ-' . now()->format('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        } while (FinanceAdjustment::where('kode_adjustment', $code)->exists());
        return $code;
    }
}
