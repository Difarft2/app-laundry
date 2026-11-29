<?php

namespace App\Services\V2\Export;

use App\Services\V2\Report\ReportService;
use App\Services\V2\Shared\BiClock;
use InvalidArgumentException;

/**
 * Ekspor PDF dan XLSX untuk RPT-01 s.d. RPT-14.
 *
 * Keduanya memanggil ReportService::data() yang sama, sehingga periode,
 * filter, ringkasan, dan rincian identik dengan laporan/drill-down.
 */
final class ExportService
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ReportPdfRenderer $pdfRenderer,
        private readonly XlsxWriter $xlsxWriter,
        private readonly BiClock $clock,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function pdf(string $reportId, array $filters): string
    {
        return $this->pdfRenderer->render($this->reports->data($reportId, $filters));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function xlsx(string $reportId, array $filters): string
    {
        $data = $this->reports->data($reportId, $filters);
        $summary = $this->summaryRows($data);
        $details = $this->detailRows($data['details'] ?? []);

        return $this->xlsxWriter->write($summary, $details);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function filename(string $reportId, array $filters, string $format): string
    {
        $format = strtolower($format);

        if (! in_array($format, ['pdf', 'xlsx'], true)) {
            throw new InvalidArgumentException('Format ekspor tidak didukung.');
        }

        $period = (string) ($filters['period'] ?? 'monthly');
        $timestamp = $this->clock->now()->format('Ymd_His');

        return $reportId.'-'.$period.'-'.$timestamp.'.'.$format;
    }

    public function contentType(string $format): string
    {
        return match (strtolower($format)) {
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/octet-stream',
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<list<mixed>>
     */
    private function summaryRows(array $data): array
    {
        $metadata = $data['metadata'] ?? [];
        $period = $metadata['period'] ?? [];
        $creator = $metadata['creator'] ?? [];

        $rows = [
            ['Laporan', (string) ($metadata['report_name'] ?? '')],
            ['ID laporan', (string) ($metadata['report_id'] ?? '')],
            ['Deskripsi', (string) ($metadata['description'] ?? '')],
            ['Periode', (string) ($period['label'] ?? '').' ('.(string) ($period['type'] ?? '').')'],
            ['Rentang', (string) ($period['start'] ?? '').' s.d. '.(string) ($period['end'] ?? '')],
            ['Zona waktu', (string) ($period['timezone'] ?? BiClock::TIMEZONE)],
            ['Filter', $this->formatFilters($metadata['filters'] ?? [])],
            ['Waktu cetak', (string) ($metadata['printed_at'] ?? '')],
            ['Pembuat', (string) ($creator['name'] ?? 'Sistem')],
            ['Drill-down', (string) ($data['drilldown']['url'] ?? '')],
            [],
            ['Komponen', 'Nilai', 'Satuan', 'KPI', 'Sumber', 'Catatan'],
        ];

        foreach ($data['summary'] ?? [] as $entry) {
            $rows[] = [
                (string) ($entry['label'] ?? ''),
                $entry['value'] ?? null,
                (string) ($entry['unit'] ?? ''),
                (string) ($entry['kpi'] ?? ''),
                (string) ($entry['source'] ?? 'Detail laporan'),
                (string) ($entry['note'] ?? ''),
            ];
        }

        $notes = $metadata['definitions'] ?? [];

        if ($notes !== []) {
            $rows[] = [];
            $rows[] = ['Catatan definisi'];

            foreach ($notes as $note) {
                $rows[] = [(string) $note];
            }
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $details
     * @return list<list<mixed>>
     */
    private function detailRows(array $details): array
    {
        if ($details === []) {
            return [['Keterangan', 'Tidak ada transaksi pada filter ini.']];
        }

        $columns = [];

        foreach ($details as $row) {
            foreach (array_keys($row) as $key) {
                if (! in_array($key, $columns, true)) {
                    $columns[] = $key;
                }
            }
        }

        $rows = [array_map(static fn (string $key): string => str_replace('_', ' ', $key), $columns)];

        foreach ($details as $row) {
            $cells = [];

            foreach ($columns as $column) {
                $cells[] = $row[$column] ?? null;
            }

            $rows[] = $cells;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function formatFilters(array $filters): string
    {
        $parts = [];

        foreach ($filters as $key => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_map('strval', $value));
            }

            $parts[] = $key.': '.(string) $value;
        }

        return $parts === [] ? '-' : implode('; ', $parts);
    }
}
