<?php

namespace App\Services\V2\Finance;

use App\Models\Pengeluaran;
use App\Models\Pesanan;
use App\Models\V2\CashAccount;
use App\Models\V2\CashLedgerEntry;
use App\Models\V2\FinanceAdjustment;
use App\Models\V2\FinanceCategory;
use App\Models\V2\FinanceCustomerAdvance;
use App\Models\V2\FinanceRefundRecord;
use App\Models\V2\FinanceRevenueRecognition;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use App\Services\V2\Shared\BiPeriodService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class P3FinanceReportService
{
    public function __construct(
        private readonly BiPeriodService $periods,
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly ProfitLossService $profitLoss,
        private readonly CashFlowService $cashFlow,
        private readonly ReceivableService $receivables,
        private readonly RevenueRecognitionService $revenue,
        private readonly FinanceRefundService $refunds,
    ) {
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function dashboard(array $filters): array
    {
        $period = $this->periods->resolve($filters);
        $from = $period['start']->toDateString();
        $to = $period['end']->toDateString();
        $prevFrom = $period['previous_start']->toDateString();
        $prevTo = $period['previous_end']->toDateString();

        $pl = $this->profitLoss->summarize($from, $to);
        $prevPl = $this->profitLoss->summarize($prevFrom, $prevTo);
        $cf = $this->cashFlow->summarize(null, $from, $to);
        $prevCf = $this->cashFlow->summarize(null, $prevFrom, $prevTo);
        $aging = $this->receivables->aging($to . ' 23:59:59');
        $outstandingAdvance = $this->numbers->money(FinanceCustomerAdvance::query()->where('status', 'outstanding')->sum('amount_remaining'));
        $refundLiability = $this->numbers->money(FinanceRefundRecord::query()->where('status', 'approved_unpaid')->sum('amount'));
        $unpaidExpenseLiability = $this->numbers->money(Pengeluaran::query()
            ->where('status_pengeluaran', 'berlaku')
            ->whereNull('void_at')
            ->whereIn('payment_status', ['belum_dibayar', 'sebagian_dibayar'])
            ->selectRaw('COALESCE(SUM(GREATEST(0, jumlah - COALESCE(paid_amount,0))),0) as v')
            ->value('v'));

        $metrics = [
            $this->metric('P3-REV', 'Pendapatan Jasa', $pl['pendapatan_jasa'], 'rupiah', $prevPl['pendapatan_jasa']),
            $this->metric('P3-NETREV', 'Pendapatan Bersih', $pl['pendapatan_bersih'], 'rupiah', $prevPl['pendapatan_bersih']),
            $this->metric('P3-EXP', 'Beban Usaha', $pl['beban_usaha'], 'rupiah', $prevPl['beban_usaha']),
            $this->metric('P3-PROFIT', 'Laba Bersih', $pl['laba_bersih'], 'rupiah', $prevPl['laba_bersih']),
            $this->metric('P3-CASH-END', 'Saldo Kas Akhir', $cf['totals']['ending_balance'], 'rupiah', $prevCf['totals']['ending_balance']),
            $this->metric('P3-AR', 'Piutang', $aging['summary']['total_receivable'] ?? 0, 'rupiah'),
            $this->metric('P3-ADV', 'Kewajiban Uang Muka', $outstandingAdvance, 'rupiah'),
            $this->metric('P3-RFD-LIAB', 'Kewajiban Refund', $refundLiability, 'rupiah'),
        ];

        $alerts = $this->dataQualityAlerts($from, $to);

        $periodMonth = $period['end']->format('Y-m');
        $controls = [
            'budget_over_limit' => \App\Models\V2\FinanceBudget::query()->where('period_month', $periodMonth)->get()->filter(function ($b) {
                $actual = app(FinanceBudgetService::class)->actualFor($b->period_month, $b->category_name, $b->category_id);
                return $b->amount > 0 && $actual >= (float)$b->amount;
            })->count(),
            'pending_reconciliations' => \App\Models\V2\FinanceReconciliation::query()->whereIn('status', ['open','investigated'])->count(),
            'pending_expense_approvals' => \App\Models\V2\FinanceExpenseApproval::query()->where('status', 'pending')->count(),
        ];

        return [
            'period' => $this->periodPayload($period),
            'metrics' => $metrics,
            'comparison' => [
                'previous_period' => ['from' => $prevFrom, 'to' => $prevTo],
                'pendapatan_jasa' => $this->delta($pl['pendapatan_jasa'], $prevPl['pendapatan_jasa']),
                'pendapatan_bersih' => $this->delta($pl['pendapatan_bersih'], $prevPl['pendapatan_bersih']),
                'beban_usaha' => $this->delta($pl['beban_usaha'], $prevPl['beban_usaha']),
                'laba_bersih' => $this->delta($pl['laba_bersih'], $prevPl['laba_bersih']),
                'saldo_kas_akhir' => $this->delta($cf['totals']['ending_balance'], $prevCf['totals']['ending_balance']),
            ],
            'cash_summary' => $cf['totals'],
            'receivable_summary' => $aging['summary'],
            'liabilities' => [
                'outstanding_customer_advance' => $outstandingAdvance,
                'unpaid_refund' => $refundLiability,
                'unpaid_expense' => $unpaidExpenseLiability,
            ],
            'trend' => $this->monthlyTrend($period['end']),
            'alerts' => $alerts,
            'controls' => $controls,
            'metadata' => $this->metadata('Dashboard Keuangan', $filters, $alerts),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function revenue(array $filters): array
    {
        $period = $this->periods->resolve($filters);
        $from = $period['start']->toDateString();
        $to = $period['end']->toDateString();

        $recognized = FinanceRevenueRecognition::query()
            ->with('pesanan:id_pesanan,kode_pesanan,nama_pelanggan,status_pesanan')
            ->where('status', 'posted')
            ->whereDate('recognized_at', '>=', $from)
            ->whereDate('recognized_at', '<=', $to)
            ->orderByDesc('recognized_at')
            ->get();

        $revenueAdj = $this->numbers->money(FinanceAdjustment::query()
            ->where('status', 'applied')
            ->where('affects_revenue', true)
            ->whereDate('correction_period_date', '>=', $from)
            ->whereDate('correction_period_date', '<=', $to)
            ->sum('delta_value'));
        $pendapatanJasa = $this->numbers->money($recognized->sum('net_amount') + $revenueAdj);
        $refundDibayar = $this->refunds->totalPaidForPeriod($from, $to);
        $pendapatanBersih = $this->numbers->money($pendapatanJasa - $refundDibayar);

        $advanceOutstanding = $this->numbers->money(FinanceCustomerAdvance::query()->where('status', 'outstanding')->sum('amount_remaining'));
        $aging = $this->receivables->aging($to . ' 23:59:59');

        $details = $recognized->map(fn (FinanceRevenueRecognition $r) => [
            'id_pesanan' => $r->id_pesanan,
            'kode_pesanan' => $r->pesanan?->kode_pesanan,
            'nama_pelanggan' => $r->pesanan?->nama_pelanggan,
            'recognized_at' => optional($r->recognized_at)->toDateTimeString(),
            'amount' => $this->numbers->money($r->net_amount),
            'discount_amount' => $this->numbers->money($r->discount_amount),
            'source_type' => $r->source_type,
            'status' => $r->status,
        ])->values()->all();

        $refundRows = FinanceRefundRecord::query()
            ->with('refund:id_refund,kode_refund,id_pesanan,status')
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->whereDate('paid_at', '>=', $from)
            ->whereDate('paid_at', '<=', $to)
            ->orderByDesc('paid_at')
            ->get()
            ->map(fn (FinanceRefundRecord $r) => [
                'id_refund' => $r->id_refund,
                'kode_refund' => $r->refund?->kode_refund,
                'id_pesanan' => $r->id_pesanan,
                'paid_at' => optional($r->paid_at)->toDateTimeString(),
                'amount_paid' => $this->numbers->money($r->amount),
                'status' => $r->status,
            ])->values()->all();

        $alerts = $this->dataQualityAlerts($from, $to);

        return [
            'period' => $this->periodPayload($period),
            'summary' => [
                'pendapatan_jasa' => $pendapatanJasa,
                'adjustment_pendapatan' => $revenueAdj,
                'refund_dibayar' => $refundDibayar,
                'pendapatan_bersih' => $pendapatanBersih,
                'kewajiban_uang_muka' => $advanceOutstanding,
                'piutang' => $aging['summary']['total_receivable'] ?? 0,
            ],
            'metrics' => [
                $this->metric('REV-GROSS', 'Pendapatan Jasa', $pendapatanJasa, 'rupiah'),
                $this->metric('REV-REFUND', 'Refund Dibayar', $refundDibayar, 'rupiah'),
                $this->metric('REV-NET', 'Pendapatan Bersih', $pendapatanBersih, 'rupiah'),
                $this->metric('REV-ADV', 'Kewajiban Uang Muka', $advanceOutstanding, 'rupiah'),
                $this->metric('REV-AR', 'Piutang', $aging['summary']['total_receivable'] ?? 0, 'rupiah'),
            ],
            'details' => $details,
            'refund_details' => $refundRows,
            'receivable_aging' => $aging['summary'],
            'drilldown' => ['type' => 'order', 'rows' => $details],
            'alerts' => $alerts,
            'metadata' => $this->metadata('Pendapatan', $filters, $alerts),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function expenses(array $filters): array
    {
        $period = $this->periods->resolve($filters);
        $from = $period['start']->toDateString();
        $to = $period['end']->toDateString();

        $q = Pengeluaran::query()
            ->where('status_pengeluaran', 'berlaku')
            ->whereNull('void_at')
            ->whereDate('tanggal', '>=', $from)
            ->whereDate('tanggal', '<=', $to)
            ->orderByDesc('tanggal');

        if (!empty($filters['kategori'])) {
            $kat = $filters['kategori'];
            $q->where(function ($qq) use ($kat) {
                $qq->where('kategori', $kat)->orWhere('category_id', $kat);
            });
        }
        if (!empty($filters['payment_status'])) {
            $q->where('payment_status', $filters['payment_status']);
        }

        $rows = $q->get();
        $bebanUsaha = $this->numbers->money($rows->sum('jumlah'));
        $dibayar = $this->numbers->money($rows->sum('paid_amount'));

        $cashOut = $this->numbers->money(CashLedgerEntry::query()
            ->where('status', 'posted')
            ->where('direction', 'out')
            ->where('entry_type', 'external_out')
            ->where('source_type', 'expense_payment')
            ->whereDate('occurred_at', '>=', $from)
            ->whereDate('occurred_at', '<=', $to)
            ->sum('amount'));

        $byCategory = $rows->groupBy(fn ($r) => $r->kategori ?: 'Tanpa Kategori')->map(function ($items, $cat) {
            return [
                'kategori' => $cat,
                'beban' => $this->numbers->money($items->sum('jumlah')),
                'dibayar' => $this->numbers->money($items->sum('paid_amount')),
                'jumlah_transaksi' => $items->count(),
            ];
        })->values()->all();

        $details = $rows->map(fn ($r) => [
            'id_pengeluaran' => $r->id_pengeluaran,
            'kode_pengeluaran' => $r->kode_pengeluaran,
            'tanggal' => optional($r->tanggal)->toDateString(),
            'kategori' => $r->kategori,
            'deskripsi' => $r->deskripsi,
            'beban' => $this->numbers->money($r->jumlah),
            'paid_amount' => $this->numbers->money($r->paid_amount),
            'remaining_amount' => $this->numbers->money(max(0, (float)$r->jumlah - (float)($r->paid_amount ?? 0))),
            'payment_status' => $r->payment_status,
            'status_pengeluaran' => $r->status_pengeluaran,
        ])->values()->all();

        $alerts = $this->dataQualityAlerts($from, $to);

        return [
            'period' => $this->periodPayload($period),
            'summary' => [
                'beban_usaha' => $bebanUsaha,
                'dibayar_kas' => $cashOut,
                'jumlah_beban_tercatat_dibayar' => $dibayar,
                'sisa_belum_dibayar' => $this->numbers->money(max(0, $bebanUsaha - $dibayar)),
            ],
            'metrics' => [
                $this->metric('EXP-ACCRUAL', 'Beban Usaha', $bebanUsaha, 'rupiah'),
                $this->metric('EXP-CASH', 'Kas Keluar Pembayaran Beban', $cashOut, 'rupiah'),
                $this->metric('EXP-UNPAID', 'Sisa Belum Dibayar', $this->numbers->money(max(0, $bebanUsaha - $dibayar)), 'rupiah'),
            ],
            'by_category' => $byCategory,
            'details' => $details,
            'alerts' => $alerts,
            'metadata' => $this->metadata('Pengeluaran', $filters, $alerts),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function profitLoss(array $filters): array
    {
        $period = $this->periods->resolve($filters);
        $from = $period['start']->toDateString();
        $to = $period['end']->toDateString();
        $prev = $this->profitLoss->summarize($period['previous_start']->toDateString(), $period['previous_end']->toDateString());
        $pl = $this->profitLoss->summarize($from, $to);
        $alerts = $this->dataQualityAlerts($from, $to);

        return [
            'period' => $this->periodPayload($period),
            'summary' => $pl,
            'metrics' => [
                $this->metric('PL-REV', 'Pendapatan Jasa', $pl['pendapatan_jasa'], 'rupiah', $prev['pendapatan_jasa']),
                $this->metric('PL-REFUND', 'Refund Dibayar', $pl['refund_dibayar'], 'rupiah', $prev['refund_dibayar']),
                $this->metric('PL-NETREV', 'Pendapatan Bersih', $pl['pendapatan_bersih'], 'rupiah', $prev['pendapatan_bersih']),
                $this->metric('PL-EXP', 'Beban Usaha', $pl['beban_usaha'], 'rupiah', $prev['beban_usaha']),
                $this->metric('PL-PROFIT', 'Laba Bersih', $pl['laba_bersih'], 'rupiah', $prev['laba_bersih']),
            ],
            'comparison' => [
                'previous_period' => ['from' => $period['previous_start']->toDateString(), 'to' => $period['previous_end']->toDateString()],
                'current' => $pl,
                'previous' => $prev,
                'delta' => [
                    'pendapatan_jasa' => $this->delta($pl['pendapatan_jasa'], $prev['pendapatan_jasa']),
                    'pendapatan_bersih' => $this->delta($pl['pendapatan_bersih'], $prev['pendapatan_bersih']),
                    'beban_usaha' => $this->delta($pl['beban_usaha'], $prev['beban_usaha']),
                    'laba_bersih' => $this->delta($pl['laba_bersih'], $prev['laba_bersih']),
                ],
            ],
            'adjustments' => FinanceAdjustment::query()
                ->where('status', 'applied')
                ->where('affects_revenue', true)
                ->whereDate('correction_period_date', '>=', $from)
                ->whereDate('correction_period_date', '<=', $to)
                ->orderByDesc('correction_period_date')
                ->get(['id_adjustment','kode_adjustment','id_pesanan','source_period_date','correction_period_date','delta_value','reason','adjustment_type'])
                ->map(fn ($a) => [
                    'id_adjustment' => $a->id_adjustment,
                    'kode_adjustment' => $a->kode_adjustment,
                    'id_pesanan' => $a->id_pesanan,
                    'source_period_date' => optional($a->source_period_date)->toDateString(),
                    'correction_period_date' => optional($a->correction_period_date)->toDateString(),
                    'delta_value' => $this->numbers->money($a->delta_value),
                    'reason' => $a->reason,
                    'adjustment_type' => $a->adjustment_type,
                ])->values()->all(),
            'alerts' => $alerts,
            'metadata' => $this->metadata('Laba Rugi', $filters, $alerts),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function cashFlow(array $filters): array
    {
        $period = $this->periods->resolve($filters);
        $from = $period['start']->toDateString();
        $to = $period['end']->toDateString();
        $accountId = !empty($filters['cash_account_id']) ? (int) $filters['cash_account_id'] : null;
        $cf = $this->cashFlow->summarize($accountId, $from, $to);

        $mutations = CashLedgerEntry::query()
            ->with('account:id_cash_account,nama_akun')
            ->where('status', 'posted')
            ->when($accountId, fn ($q) => $q->where('cash_account_id', $accountId))
            ->whereDate('occurred_at', '>=', $from)
            ->whereDate('occurred_at', '<=', $to)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id_ledger_entry')
            ->limit(200)
            ->get()
            ->map(fn (CashLedgerEntry $e) => [
                'id' => $e->id_ledger_entry,
                'occurred_at' => optional($e->occurred_at)->toDateTimeString(),
                'cash_account' => $e->account?->nama_akun,
                'direction' => $e->direction,
                'entry_type' => $e->entry_type,
                'amount' => $this->numbers->money($e->amount),
                'source_type' => $e->source_type,
                'source_id' => $e->source_id,
                'description' => $e->description,
                'status' => $e->status,
            ])->values()->all();

        $alerts = $this->dataQualityAlerts($from, $to);
        $cf['period'] = $this->periodPayload($period);
        $cf['mutations'] = $mutations;
        $cf['alerts'] = $alerts;
        $cf['metadata'] = $this->metadata('Arus Kas', $filters, $alerts);
        $cf['metrics'] = [
            $this->metric('CF-OPEN', 'Saldo Awal', $cf['totals']['opening_balance'], 'rupiah'),
            $this->metric('CF-IN', 'Kas Masuk', $cf['totals']['cash_in'], 'rupiah'),
            $this->metric('CF-OUT', 'Kas Keluar', $cf['totals']['cash_out'], 'rupiah'),
            $this->metric('CF-END', 'Saldo Akhir', $cf['totals']['ending_balance'], 'rupiah'),
        ];
        return $cf;
    }

    /**
     * @return array<string,mixed>
     */
    public function reports(array $filters = []): array
    {
        $period = $this->periods->resolve($filters);
        $alerts = $this->dataQualityAlerts($period['start']->toDateString(), $period['end']->toDateString());
        return [
            'period' => $this->periodPayload($period),
            'reports' => array_values($this->reportDefinitions()),
            'alerts' => $alerts,
            'metadata' => $this->metadata('Laporan Keuangan', $filters, $alerts),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function report(string $key, array $filters): array
    {
        $defs = $this->reportDefinitions();
        if (!isset($defs[$key])) {
            abort(404, 'Laporan keuangan tidak ditemukan.');
        }
        $def = $defs[$key];
        $payload = $this->reportPayload($key, $filters);
        return [
            'definition' => $def,
            'report' => $payload,
            'metadata' => $payload['metadata'] ?? [],
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function reportDrilldown(string $key, array $filters): array
    {
        $report = $this->report($key, $filters);
        $payload = $report['report'];
        return [
            'definition' => $report['definition'],
            'period' => $payload['period'] ?? null,
            'summary' => $payload['summary_rows'] ?? $payload['metrics'] ?? [],
            'details' => $payload['details'] ?? [],
            'metadata' => $payload['metadata'] ?? [],
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function reportPayload(string $key, array $filters): array
    {
        return match ($key) {
            'finance-dashboard' => $this->dashboard($filters),
            'finance-revenue' => $this->revenue($filters),
            'finance-expenses' => $this->expenses($filters),
            'finance-profit-loss' => $this->profitLoss($filters),
            'finance-cash-flow' => $this->cashFlow($filters),
            'finance-reports' => $this->reports($filters),
            default => abort(404, 'Laporan keuangan tidak ditemukan.'),
        };
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public function reportDefinitions(): array
    {
        $base = [
            'period' => ['label' => 'Periode', 'type' => 'period', 'required' => true, 'default' => 'monthly'],
            'from' => ['label' => 'Dari', 'type' => 'date', 'required' => false],
            'to' => ['label' => 'Sampai', 'type' => 'date', 'required' => false],
        ];
        return [
            'finance-dashboard' => [
                'id' => 'finance-dashboard', 'name' => 'Dashboard Keuangan', 'group' => 'Keuangan P3',
                'description' => 'Ringkasan pendapatan, pengeluaran, laba, kas, piutang, dan kewajiban.',
                'filters' => $base, 'exportable' => true,
            ],
            'finance-revenue' => [
                'id' => 'finance-revenue', 'name' => 'Pendapatan', 'group' => 'Keuangan P3',
                'description' => 'Pendapatan jasa berbasis revenue recognition, refund dibayar, pendapatan bersih, DP, piutang.',
                'filters' => $base, 'exportable' => true,
            ],
            'finance-expenses' => [
                'id' => 'finance-expenses', 'name' => 'Pengeluaran', 'group' => 'Keuangan P3',
                'description' => 'Beban usaha, pembayaran beban, status bayar, kategori, dan rincian.',
                'filters' => $base + ['kategori' => ['label' => 'Kategori', 'type' => 'string'], 'payment_status' => ['label' => 'Status Bayar', 'type' => 'string']], 'exportable' => true,
            ],
            'finance-profit-loss' => [
                'id' => 'finance-profit-loss', 'name' => 'Laba Rugi', 'group' => 'Keuangan P3',
                'description' => 'Pendapatan bersih, beban usaha, laba bersih, margin, adjustment periode koreksi.',
                'filters' => $base, 'exportable' => true,
            ],
            'finance-cash-flow' => [
                'id' => 'finance-cash-flow', 'name' => 'Arus Kas', 'group' => 'Keuangan P3',
                'description' => 'Saldo awal, kas masuk, kas keluar, transfer, saldo akhir, mutasi akun kas.',
                'filters' => $base + ['cash_account_id' => ['label' => 'Akun Kas', 'type' => 'integer']], 'exportable' => true,
            ],
            'finance-reports' => [
                'id' => 'finance-reports', 'name' => 'Pusat Laporan Keuangan', 'group' => 'Keuangan P3',
                'description' => 'Rekap laporan keuangan periode, drilldown, dan ekspor.',
                'filters' => $base, 'exportable' => true,
            ],
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function exportData(string $key, array $filters): array
    {
        $defs = $this->reportDefinitions();
        if (!isset($defs[$key])) abort(404, 'Laporan keuangan tidak ditemukan.');
        $def = $defs[$key];
        $payload = $this->reportPayload($key, $filters);
        $period = $payload['period'] ?? $this->periodPayload($this->periods->resolve($filters));

        $summary = [];
        foreach (($payload['summary'] ?? []) as $k => $v) {
            if (is_array($v)) continue;
            $summary[] = [
                'label' => $this->labelize($k),
                'value' => $v,
                'unit' => is_numeric($v) ? 'rupiah' : '',
                'kpi' => '',
                'source' => 'P3 Finance Service',
                'note' => '',
            ];
        }
        foreach (($payload['metrics'] ?? []) as $m) {
            $summary[] = [
                'label' => $m['label'] ?? $m['code'] ?? '',
                'value' => $m['value'] ?? null,
                'unit' => $m['unit'] ?? '',
                'kpi' => $m['code'] ?? '',
                'source' => 'P3 Finance Service',
                'note' => $m['status'] ?? '',
            ];
        }

        $details = $payload['details'] ?? $payload['mutations'] ?? $payload['accounts'] ?? [];
        if ($key === 'finance-reports') {
            $details = $payload['reports'] ?? [];
        }
        if ($key === 'finance-profit-loss' && empty($details)) {
            $details = $payload['adjustments'] ?? [];
        }

        return [
            'metadata' => [
                'report_id' => strtoupper($key),
                'report_name' => $def['name'],
                'title' => $def['name'],
                'description' => $def['description'],
                'period' => [
                    'type' => $period['period'] ?? ($filters['period'] ?? 'monthly'),
                    'label' => $period['label'] ?? ($period['period'] ?? 'monthly'),
                    'start' => $period['from'] ?? $period['start'] ?? '',
                    'end' => $period['to'] ?? $period['end'] ?? '',
                    'timezone' => BiClock::TIMEZONE,
                ],
                'filters' => $filters,
                'printed_at' => $this->clock->now()->format('Y-m-d H:i:s'),
                'printed_at_iso' => $this->clock->now()->toIso8601String(),
                'timezone' => BiClock::TIMEZONE,
                'creator' => $filters['creator'] ?? ['id' => null, 'name' => 'Sistem'],
                'definitions' => [
                    'Pendapatan jasa diakui saat pesanan selesai (accrual).',
                    'Refund mengurangi pendapatan bersih hanya saat dibayar (paid_at).',
                    'Transfer antar akun netral terhadap total kas.',
                    'OP-01/OP-02 tetap Pending; data historis tidak di-backfill otomatis.',
                ],
            ],
            'summary' => $summary,
            'details' => is_array($details) ? array_values($details) : [],
            'drilldown' => [
                'url' => '/api/v2/finance/reports/' . $key . '/drilldown',
                'method' => 'GET',
                'parameters' => $filters,
                'targets' => ['pesanan', 'transaksi_sumber', 'mutasi_kas'],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function metadata(string $menu, array $filters, array $alerts): array
    {
        return [
            'menu' => $menu,
            'generated_at' => $this->clock->now()->toIso8601String(),
            'timezone' => BiClock::TIMEZONE,
            'filters' => $filters,
            'op_status' => ['OP-01' => 'Pending', 'OP-02' => 'Pending'],
            'data_quality' => [
                'incomplete' => collect($alerts)->contains(fn ($a) => ($a['type'] ?? '') === 'incomplete'),
                'unreconciled' => collect($alerts)->contains(fn ($a) => ($a['type'] ?? '') === 'unreconciled'),
                'alerts' => $alerts,
            ],
        ];
    }

    private function periodPayload($period): array
    {
        return [
            'period' => $period['period'],
            'from' => $period['start']->toDateString(),
            'to' => $period['end']->toDateString(),
            'label' => $period['start']->toDateString() . ' s.d. ' . $period['end']->toDateString(),
            'timezone' => BiClock::TIMEZONE,
            'previous' => [
                'from' => $period['previous_start']->toDateString(),
                'to' => $period['previous_end']->toDateString(),
            ],
        ];
    }

    private function metric(string $code, string $label, mixed $value, ?string $unit = null, mixed $previous = null): array
    {
        $m = [
            'code' => $code,
            'label' => $label,
            'value' => is_numeric($value) ? $this->numbers->money($value) : $value,
            'unit' => $unit,
        ];
        if ($previous !== null && is_numeric($previous) && is_numeric($value)) {
            $prev = $this->numbers->money($previous);
            $cur = $this->numbers->money($value);
            $m['previousValue'] = $prev;
            $m['change'] = $this->numbers->money($cur - $prev);
            $m['changePercent'] = $prev == 0.0 ? null : $this->numbers->money((($cur - $prev) / abs($prev)) * 100);
        }
        return $m;
    }

    private function delta(mixed $current, mixed $previous): array
    {
        $cur = $this->numbers->money($current);
        $prev = $this->numbers->money($previous);
        return [
            'current' => $cur,
            'previous' => $prev,
            'delta' => $this->numbers->money($cur - $prev),
            'delta_percent' => $prev == 0.0 ? null : $this->numbers->money((($cur - $prev) / abs($prev)) * 100),
        ];
    }

    public function dataQualityAlerts(string $from, string $to): array
    {
        $alerts = [];
        $alerts[] = ['type' => 'pending', 'severity' => 'info', 'message' => 'OP-01 (tanggal cutover) dan OP-02 (saldo awal aktual) masih Pending. Angka operasional belum dapat diklaim final cutover.'];

        $missingCompletedAt = Pesanan::query()
            ->where('status_pesanan', 'selesai')
            ->whereNull('void_at')
            ->whereNull('completed_at')
            ->whereDate('updated_at', '>=', $from)
            ->whereDate('updated_at', '<=', $to)
            ->count();
        if ($missingCompletedAt > 0) {
            $alerts[] = ['type' => 'incomplete', 'severity' => 'warning', 'message' => "{$missingCompletedAt} pesanan selesai belum memiliki completed_at kanonik; data dapat belum lengkap."];
        }

        $unrecognized = Pesanan::query()
            ->where('status_pesanan', 'selesai')
            ->whereNull('void_at')
            ->whereNotIn('id_pesanan', \App\Models\V2\FinanceRevenueRecognition::query()->where('status', 'posted')->select('id_pesanan'))
            ->count();
        if ($unrecognized > 0) {
            $alerts[] = ['type' => 'incomplete', 'severity' => 'warning', 'message' => "{$unrecognized} pesanan selesai belum memiliki pengakuan pendapatan (revenue recognition). Jalankan backfill idempotent finance:backfill-revenue-recognitions pada environment yang sesuai."];
        }

        $unreconciled = \App\Models\V2\PaymentReconciliation::query()
            ->where('status', '!=', 'seimbang')
            ->count();
        if ($unreconciled > 0) {
            $alerts[] = ['type' => 'unreconciled', 'severity' => 'warning', 'message' => "{$unreconciled} rekonsiliasi pembayaran belum seimbang."];
        }

        $pendingRefunds = FinanceRefundRecord::query()->whereIn('status', ['approved_unpaid', 'partially_paid'])->count();
        if ($pendingRefunds > 0) {
            $alerts[] = ['type' => 'info', 'severity' => 'info', 'message' => "{$pendingRefunds} kewajiban refund belum lunas."];
        }

        return $alerts;
    }

    private function monthlyTrend(CarbonImmutable $end): array
    {
        $points = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthEnd = $end->subMonthsNoOverflow($i)->endOfMonth();
            $from = $monthEnd->copy()->startOfMonth()->toDateString();
            $to = $monthEnd->toDateString();
            $pl = $this->profitLoss->summarize($from, $to);
            $points[] = [
                'period' => $monthEnd->format('Y-m'),
                'label' => $monthEnd->format('M Y'),
                'pendapatan_bersih' => $pl['pendapatan_bersih'],
                'beban_usaha' => $pl['beban_usaha'],
                'laba_bersih' => $pl['laba_bersih'],
            ];
        }
        return $points;
    }

    private function labelize(string $key): string
    {
        return str($key)->replace('_', ' ')->title()->toString();
    }
}
