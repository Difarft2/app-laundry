<?php

namespace App\Services\V2\Finance;

use App\Models\Pesanan;
use App\Models\V2\FinanceAdjustment;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use Illuminate\Support\Collection;

final class ReceivableService
{
    public function __construct(
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
    ) {
    }

    /**
     * @return array{items: Collection<int, array<string,mixed>>, summary: array<string,mixed>}
     */
    public function aging(?string $asOf = null): array
    {
        $asOfDate = $asOf ? now()->parse($asOf)->timezone('Asia/Jakarta') : $this->clock->now();
        $orders = Pesanan::query()
            ->where('status_pesanan', 'selesai')
            ->whereNull('void_at')
            ->with(['pembayaran' => function ($q) {
                $q->where('status_pembayaran', 'berhasil')->whereNull('void_at');
            }])
            ->get();

        $buckets = ['0_7' => 0.0, '8_30' => 0.0, 'over_30' => 0.0];
        $items = collect();

        foreach ($orders as $order) {
            $paid = $this->numbers->money($order->pembayaran->sum('amount_applied'));
            $receivable = $this->numbers->money(max(0, $this->numbers->money($order->total_harga) - $paid));
            $adjDelta = $this->numbers->money(FinanceAdjustment::query()
                ->where('status', 'applied')
                ->where('affects_receivable', true)
                ->where('id_pesanan', $order->id_pesanan)
                ->whereDate('correction_period_date', '<=', $asOfDate->toDateString())
                ->sum('delta_value'));
            $receivable = $this->numbers->money(max(0, $receivable + $adjDelta));
            if ($receivable <= 0) {
                continue;
            }
            $completedAt = $order->completed_at ?? $order->tanggal_selesai;
            $days = $completedAt ? $completedAt->copy()->timezone('Asia/Jakarta')->diffInDays($asOfDate) : 0;
            $bucket = $days <= 7 ? '0_7' : ($days <= 30 ? '8_30' : 'over_30');
            $buckets[$bucket] = $this->numbers->money($buckets[$bucket] + $receivable);
            $items->push([
                'id_pesanan' => $order->id_pesanan,
                'kode_pesanan' => $order->kode_pesanan,
                'completed_at' => $completedAt?->toDateTimeString(),
                'days' => $days,
                'bucket' => $bucket,
                'total_harga' => $this->numbers->money($order->total_harga),
                'paid_applied' => $paid,
                'adjustment_delta' => $adjDelta,
                'receivable' => $receivable,
            ]);
        }

        return [
            'items' => $items->values(),
            'summary' => [
                'as_of' => $asOfDate->toDateTimeString(),
                'total_receivable' => $this->numbers->money(array_sum($buckets)),
                'bucket_0_7' => $this->numbers->money($buckets['0_7']),
                'bucket_8_30' => $this->numbers->money($buckets['8_30']),
                'bucket_over_30' => $this->numbers->money($buckets['over_30']),
                'count' => $items->count(),
            ],
        ];
    }
}
