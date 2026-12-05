<?php

namespace App\Services\V2\Finance;

use App\Models\Pesanan;
use App\Models\User;
use App\Models\V2\FinanceRevenueRecognition;
use App\Services\V2\Shared\BiAuditService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RevenueRecognitionService
{
    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly BiAuditService $audit,
    ) {
    }

    /**
     * Recognize revenue when an order is completed (status selesai).
     * Idempotent by order id.
     */
    public function recognizeForCompletedOrder(Pesanan $order, ?User $actor = null): FinanceRevenueRecognition
    {
        return DB::transaction(function () use ($order, $actor): FinanceRevenueRecognition {
            $order = Pesanan::query()->whereKey($order->id_pesanan)->lockForUpdate()->firstOrFail();

            if ((string) $order->status_pesanan !== 'selesai') {
                throw ValidationException::withMessages(['order' => 'Pendapatan hanya dapat diakui saat pesanan selesai.']);
            }
            if ($order->void_at !== null) {
                throw ValidationException::withMessages(['order' => 'Pesanan void tidak dapat diakui sebagai pendapatan.']);
            }

            $key = 'revenue_recognized:order:' . $order->id_pesanan;
            $existing = FinanceRevenueRecognition::query()->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            // Gunakan hanya tanggal penyelesaian yang dapat dibuktikan.
            $recognizedAt = $order->completed_at ?? $order->tanggal_selesai;
            if (! $recognizedAt) {
                throw ValidationException::withMessages([
                    'completed_at' => 'Pesanan selesai tanpa tanggal penyelesaian kanonik (completed_at/tanggal_selesai) tidak dapat di-posting otomatis. Periksa histori pesanan.',
                ]);
            }
            $periodDate = $recognizedAt->copy()->timezone('Asia/Jakarta')->toDateString();
            $gross = $this->numbers->money($order->subtotal ?? 0);
            $discount = $this->numbers->money($order->diskon ?? 0);
            $net = $this->numbers->money(max(0, $this->numbers->money($order->total_harga ?? ($gross - $discount))));

            $record = FinanceRevenueRecognition::create([
                'id_pesanan' => $order->id_pesanan,
                'recognized_at' => $recognizedAt,
                'period_date' => $periodDate,
                'gross_amount' => $gross,
                'discount_amount' => $discount,
                'net_amount' => $net,
                'status' => 'posted',
                'source_type' => 'order_completion',
                'source_id' => $order->id_pesanan,
                'idempotency_key' => $key,
                'metadata' => [
                    'kode_pesanan' => $order->kode_pesanan,
                    'total_harga' => $net,
                ],
                'actor_id' => $actor?->id,
                'actor_name' => $actor?->name ?? 'system',
            ]);

            $this->audit->record(
                'finance_revenue_recognition',
                $record->id_revenue_recognition,
                'recognize',
                $actor,
                'Pengakuan pendapatan saat pesanan selesai',
                [],
                $record->toArray()
            );

            return $record;
        });
    }

    public function voidForOrder(Pesanan $order, ?User $actor = null, ?string $reason = null): ?FinanceRevenueRecognition
    {
        return DB::transaction(function () use ($order, $actor, $reason): ?FinanceRevenueRecognition {
            $record = FinanceRevenueRecognition::query()
                ->where('id_pesanan', $order->id_pesanan)
                ->where('status', 'posted')
                ->lockForUpdate()
                ->first();
            if (! $record) {
                return null;
            }
            $before = $record->toArray();
            $record->status = 'void';
            $record->metadata = array_merge($record->metadata ?? [], ['void_reason' => $reason]);
            $record->save();
            $this->audit->record('finance_revenue_recognition', $record->id_revenue_recognition, 'void', $actor, $reason, $before, $record->toArray());
            return $record;
        });
    }

    public function totalRecognizedForPeriod(string $from, string $to): float
    {
        $sum = FinanceRevenueRecognition::query()
            ->where('status', 'posted')
            ->whereDate('period_date', '>=', $from)
            ->whereDate('period_date', '<=', $to)
            ->sum('net_amount');
        return $this->numbers->money($sum);
    }
}
