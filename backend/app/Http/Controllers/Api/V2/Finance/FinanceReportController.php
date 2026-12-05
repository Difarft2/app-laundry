<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Services\V2\Export\ReportPdfRenderer;
use App\Services\V2\Export\XlsxWriter;
use App\Services\V2\Finance\P3FinanceReportService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FinanceReportController extends V2Controller
{
    public function __construct(
        private readonly P3FinanceReportService $reports,
        private readonly BiAccessService $access,
        private readonly XlsxWriter $xlsx,
        private readonly ReportPdfRenderer $pdf,
    ) {
    }

    public function dashboard(Request $request): JsonResponse
    {
        $this->allowView($request);
        return $this->success($this->reports->dashboard($this->filters($request)));
    }

    public function revenue(Request $request): JsonResponse
    {
        $this->allowView($request);
        return $this->success($this->reports->revenue($this->filters($request)));
    }

    public function expenses(Request $request): JsonResponse
    {
        $this->allowExpenseView($request);
        return $this->success($this->reports->expenses($this->filters($request)));
    }

    public function profitLoss(Request $request): JsonResponse
    {
        $this->allowView($request);
        return $this->success($this->reports->profitLoss($this->filters($request)));
    }

    public function cashFlow(Request $request): JsonResponse
    {
        $this->allowView($request);
        return $this->success($this->reports->cashFlow($this->filters($request)));
    }

    public function reports(Request $request): JsonResponse
    {
        $this->allowView($request);
        return $this->success($this->reports->reports($this->filters($request)));
    }

    public function report(Request $request, string $report): JsonResponse
    {
        $this->allowViewForReport($request, $report);
        return $this->success($this->reports->report($report, $this->filters($request)));
    }

    public function drilldown(Request $request, string $report): JsonResponse
    {
        $this->allowViewForReport($request, $report);
        return $this->success($this->reports->reportDrilldown($report, $this->filters($request)));
    }

    public function export(Request $request, string $report): Response
    {
        $actor = $this->actor($request);
        $this->allowViewForReport($request, $report);
        $this->access->allow($actor, 'bi.export');

        $filters = $this->filters($request);
        $format = strtolower((string) $request->query('format', 'xlsx'));
        if (!in_array($format, ['pdf', 'xlsx'], true)) {
            abort(422, 'Format ekspor harus pdf atau xlsx.');
        }

        $data = $this->reports->exportData($report, $filters);
        $binary = $format === 'pdf' ? $this->pdf->render($data) : $this->xlsx->write(
            $this->summaryRows($data),
            $this->detailRows($data['details'] ?? [])
        );

        $filename = strtoupper($report) . '-' . ($filters['period'] ?? 'monthly') . '-' . now()->format('Ymd_His') . '.' . $format;
        $contentType = $format === 'pdf'
            ? 'application/pdf'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response($binary, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($binary),
            'X-Report-ID' => strtoupper($report),
            'X-Export-Format' => $format,
        ]);
    }

    private function allowView(Request $request): void
    {
        $actor = $this->actor($request);
        $perms = ['bi.finance.dashboard.view', 'bi.finance.reports.view', 'bi.finance.transactions.view'];
        foreach ($perms as $perm) {
            if ($this->access->has($actor, $perm)) {
                return;
            }
        }
        abort(403, 'Izin melihat laporan keuangan BI diperlukan.');
    }

    private function allowExpenseView(Request $request): void
    {
        $actor = $this->actor($request);
        if ($this->access->has($actor, 'bi.expenses.view')) {
            return;
        }
        abort(403, 'Izin melihat pengeluaran diperlukan.');
    }

    private function allowViewForReport(Request $request, string $report): void
    {
        // Expense reports are Owner-only.
        $expenseReports = ['finance-expenses', 'rpt-02', 'expense', 'expenses', 'pengeluaran'];
        if (in_array(strtolower($report), $expenseReports, true)) {
            $this->allowExpenseView($request);
            return;
        }

        $this->allowView($request);
    }

    /**
     * @return array<string,mixed>
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['sometimes', 'string', 'in:daily,weekly,monthly,yearly,custom'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'required_if:period,custom'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'required_if:period,custom'],
            'cash_account_id' => ['sometimes', 'nullable', 'integer'],
            'kategori' => ['sometimes', 'nullable', 'string', 'max:150'],
            'payment_status' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);
        if (empty($validated['period'])) $validated['period'] = 'monthly';
        $validated['creator'] = ['id' => $this->actor($request)->getKey(), 'name' => (string) $this->actor($request)->name];
        return $validated;
    }

    /**
     * @param array<string,mixed> $data
     * @return list<list<mixed>>
     */
    private function summaryRows(array $data): array
    {
        $metadata = $data['metadata'] ?? [];
        $period = $metadata['period'] ?? [];
        $rows = [
            ['Laporan', (string) ($metadata['report_name'] ?? '')],
            ['ID laporan', (string) ($metadata['report_id'] ?? '')],
            ['Periode', (string) ($period['label'] ?? '') . ' (' . (string) ($period['type'] ?? '') . ')'],
            ['Rentang', (string) ($period['start'] ?? '') . ' s.d. ' . (string) ($period['end'] ?? '')],
            ['Zona waktu', (string) ($period['timezone'] ?? 'Asia/Jakarta')],
            ['Waktu cetak', (string) ($metadata['printed_at'] ?? '')],
            ['Pembuat', (string) (($metadata['creator']['name'] ?? 'Sistem'))],
            [],
            ['Komponen', 'Nilai', 'Satuan', 'KPI', 'Sumber', 'Catatan'],
        ];
        foreach (($data['summary'] ?? []) as $entry) {
            $rows[] = [
                (string) ($entry['label'] ?? ''),
                $entry['value'] ?? null,
                (string) ($entry['unit'] ?? ''),
                (string) ($entry['kpi'] ?? ''),
                (string) ($entry['source'] ?? 'P3 Finance Service'),
                (string) ($entry['note'] ?? ''),
            ];
        }
        return $rows;
    }

    /**
     * @param mixed $details
     * @return list<list<mixed>>
     */
    private function detailRows(mixed $details): array
    {
        if (!is_array($details) || $details === []) {
            return [['Keterangan', 'Tidak ada transaksi pada filter ini.']];
        }
        $columns = [];
        foreach ($details as $row) {
            if (!is_array($row)) continue;
            foreach (array_keys($row) as $k) {
                if (!in_array($k, $columns, true)) $columns[] = $k;
            }
        }
        $rows = [array_map(fn ($k) => str_replace('_', ' ', (string) $k), $columns)];
        foreach ($details as $row) {
            if (!is_array($row)) continue;
            $cells = [];
            foreach ($columns as $col) $cells[] = $row[$col] ?? null;
            $rows[] = $cells;
        }
        return $rows;
    }
}
