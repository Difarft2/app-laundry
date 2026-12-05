<?php

namespace App\Services\V2\Finance;

use App\Models\User;
use App\Models\V2\CashLedgerEntry;
use App\Models\V2\FinanceRefundRecord;
use App\Models\V2\Refund;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;

final class FinanceRefundService
{
    public function __construct(
        private readonly BiNumberService $numbers,
        private readonly BiAuditService $audit,
    ) {
    }

    public function syncApproved(Refund $refund, ?User $actor = null): ?FinanceRefundRecord
    {
        return DB::transaction(function () use ($refund, $actor): ?FinanceRefundRecord {
            $refund = Refund::query()->whereKey($refund->id_refund)->lockForUpdate()->firstOrFail();
            $record = FinanceRefundRecord::query()->where('id_refund', $refund->id_refund)->lockForUpdate()->first();
            $payload = [
                'id_refund' => $refund->id_refund,
                'id_pesanan' => $refund->id_pesanan,
                'amount' => $this->numbers->money($refund->nominal),
                'approved_at' => $refund->approved_at,
                'paid_at' => $refund->paid_at,
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?? 'system',
            ];

            // Ditolak/void tidak boleh meninggalkan kewajiban refund.
            // Jika belum pernah disetujui, jangan membuat finance_refund_records palsu.
            if (in_array($refund->status, ['ditolak', 'void'], true)) {
                if (! $record) {
                    return null;
                }

                $before = $record->toArray();
                $record->status = 'void';
                $record->amount = $this->numbers->money($refund->nominal);
                $record->save();
                $this->audit->record('finance_refund_record', $record->id_finance_refund_record, 'sync', $actor, 'Refund ditolak/void; kewajiban refund dibatalkan', $before, $record->toArray());
                return $record;
            }

            if (! $record) {
                $record = FinanceRefundRecord::create(array_merge($payload, [
                    'status' => $refund->paid_at ? 'paid' : 'approved_unpaid',
                    'revenue_deduction_idempotency_key' => 'refund_revenue_deduction:refund:' . $refund->id_refund,
                    'cash_out_idempotency_key' => 'refund_cash_out:refund:' . $refund->id_refund,
                ]));
                $this->audit->record('finance_refund_record', $record->id_finance_refund_record, 'sync_approved', $actor, 'Kewajiban refund dicatat', [], $record->toArray());
                return $record;
            }

            $before = $record->toArray();
            if ($refund->paid_at) {
                $record->status = 'paid';
                $record->paid_at = $refund->paid_at;
            } elseif ($refund->approved_at) {
                $record->status = $record->status === 'paid' ? 'paid' : 'approved_unpaid';
                $record->approved_at = $refund->approved_at;
            }
            $record->amount = $this->numbers->money($refund->nominal);
            $record->save();
            $this->audit->record('finance_refund_record', $record->id_finance_refund_record, 'sync', $actor, null, $before, $record->toArray());
            return $record;
        });
    }

    public function markPaid(Refund $refund, ?User $actor = null, ?CashLedgerEntry $cashOutEntry = null): FinanceRefundRecord
    {
        $record = $this->syncApproved($refund, $actor);
        if ($record === null) {
            throw new \RuntimeException('Refund ditolak/void tidak dapat ditandai dibayarkan.');
        }
        return DB::transaction(function () use ($record, $refund, $actor, $cashOutEntry): FinanceRefundRecord {
            $record = FinanceRefundRecord::query()->whereKey($record->id_finance_refund_record)->lockForUpdate()->firstOrFail();
            $before = $record->toArray();
            $record->status = 'paid';
            $record->paid_at = $refund->paid_at ?? $record->paid_at;
            if ($cashOutEntry) {
                $record->cash_ledger_entry_id = $cashOutEntry->id_ledger_entry;
            }
            $record->save();
            $this->audit->record('finance_refund_record', $record->id_finance_refund_record, 'mark_paid', $actor, 'Refund dibayar - pengurang pendapatan bersih dan kas keluar', $before, $record->toArray());
            return $record;
        });
    }

    public function totalPaidForPeriod(string $from, string $to): float
    {
        $sum = FinanceRefundRecord::query()
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->whereDate('paid_at', '>=', $from)
            ->whereDate('paid_at', '<=', $to)
            ->sum('amount');
        return $this->numbers->money($sum);
    }

    public function totalOutstandingLiability(): float
    {
        return $this->numbers->money(FinanceRefundRecord::query()->where('status', 'approved_unpaid')->sum('amount'));
    }
}
