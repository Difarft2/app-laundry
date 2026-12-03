<?php

namespace App\Services\V2\Finance;

use App\Models\Pengeluaran;
use App\Models\V2\FinanceAdjustment;
use App\Services\V2\Shared\BiNumberService;

final class ProfitLossService
{
    public function __construct(
        private readonly BiNumberService $numbers,
        private readonly RevenueRecognitionService $revenue,
        private readonly FinanceRefundService $refunds,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function summarize(string $from, string $to): array
    {
        $pendapatanJasa = $this->revenue->totalRecognizedForPeriod($from, $to);
        $revenueAdjustment = $this->numbers->money(FinanceAdjustment::query()
            ->where('status', 'applied')
            ->where('affects_revenue', true)
            ->whereDate('correction_period_date', '>=', $from)
            ->whereDate('correction_period_date', '<=', $to)
            ->sum('delta_value'));
        $pendapatanJasa = $this->numbers->money($pendapatanJasa + $revenueAdjustment);
        $refundDibayar = $this->refunds->totalPaidForPeriod($from, $to);
        $pendapatanBersih = $this->numbers->money($pendapatanJasa - $refundDibayar);

        $bebanUsaha = $this->numbers->money(Pengeluaran::query()
            ->where('status_pengeluaran', 'berlaku')
            ->whereNull('void_at')
            ->whereDate('tanggal', '>=', $from)
            ->whereDate('tanggal', '<=', $to)
            ->sum('jumlah'));

        $labaBersih = $this->numbers->money($pendapatanBersih - $bebanUsaha);
        $margin = $pendapatanBersih == 0.0 ? null : $this->numbers->money(($labaBersih / $pendapatanBersih) * 100);

        return [
            'period' => ['from' => $from, 'to' => $to],
            'pendapatan_jasa' => $pendapatanJasa,
            'adjustment_pendapatan' => $revenueAdjustment,
            'refund_dibayar' => $refundDibayar,
            'pendapatan_bersih' => $pendapatanBersih,
            'beban_usaha' => $bebanUsaha,
            'laba_bersih' => $labaBersih,
            'margin_persen' => $margin,
            'margin_label' => $margin === null ? 'N/A' : null,
        ];
    }
}
