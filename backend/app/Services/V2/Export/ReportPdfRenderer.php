<?php

namespace App\Services\V2\Export;

use App\Services\V2\Shared\BiClock;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Render laporan menjadi PDF binary dengan metadata, ringkasan, dan rincian.
 */
final class ReportPdfRenderer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function render(array $data): string
    {
        $metadata = $data['metadata'] ?? [];
        $period = $metadata['period'] ?? [];
        $creator = $metadata['creator'] ?? [];
        $summary = $data['summary'] ?? [];
        $details = $data['details'] ?? [];

        $html = '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
            .'<title>'.$this->e((string) ($metadata['report_name'] ?? 'Laporan')).'</title>'
            .'<style>'
            .'@page { size: A4 landscape; margin: 12mm; }'
            .'body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; }'
            .'h1 { font-size: 17px; margin: 0 0 4px 0; }'
            .'h2 { font-size: 12px; margin: 14px 0 6px 0; }'
            .'table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }'
            .'th, td { border: 1px solid #9ca3af; padding: 4px 5px; text-align: left; vertical-align: top; }'
            .'th { background: #e5e7eb; font-weight: bold; }'
            .'td.num, th.num { text-align: right; }'
            .'.meta { width: 100%; } .meta th { width: 18%; }'
            .'.note { color: #4b5563; font-size: 8px; }'
            .'.footer { margin-top: 10px; font-size: 8px; color: #4b5563; }'
            .'</style></head><body>';

        $html .= '<h1>'.$this->e((string) ($metadata['report_name'] ?? 'Laporan')).' ('.$this->e((string) ($metadata['report_id'] ?? '')).')</h1>';
        $html .= '<p class="note">'.$this->e((string) ($metadata['description'] ?? '')).'</p>';

        $html .= '<h2>Informasi Laporan</h2>';
        $html .= $this->table([
            ['Nama laporan', $metadata['report_name'] ?? ''],
            ['Periode', ($period['label'] ?? '').' ('.$period['type'] ?? ''.', '.$period['timezone'] ?? ''.')'],
            ['Rentang', ($period['start'] ?? '').' s.d. '.($period['end'] ?? '')],
            ['Filter', $this->formatFilters($metadata['filters'] ?? [])],
            ['Waktu cetak', ($metadata['printed_at'] ?? '').' '.$period['timezone'] ?? ''],
            ['Pembuat', ($creator['name'] ?? 'Sistem').($creator['id'] ? ' (ID: '.$creator['id'].')' : '')],
            ['Drill-down', ($data['drilldown']['url'] ?? '')],
        ], false);

        $html .= '<h2>Ringkasan</h2>';
        $summaryRows = [];

        foreach ($summary as $entry) {
            $summaryRows[] = [
                $entry['label'] ?? '',
                $this->formatValue($entry['value'] ?? null, (string) ($entry['unit'] ?? '')),
                $entry['unit'] ?? '',
                $entry['kpi'] ?? '-',
                $entry['source'] ?? 'Detail laporan',
                $entry['note'] ?? '',
            ];
        }

        $html .= $this->table(
            [['Komponen', 'Nilai', 'Satuan', 'KPI', 'Sumber', 'Catatan']] + $summaryRows,
            true,
            [1, 1, 1, 1, 1, 1],
            [1]
        );

        $html .= '<h2>Rincian</h2>';
        $html .= $this->detailTable($details);

        $definitions = $metadata['definitions'] ?? [];

        if ($definitions !== []) {
            $html .= '<h2>Catatan Definisi</h2><ul>';

            foreach ($definitions as $note) {
                $html .= '<li>'.$this->e((string) $note).'</li>';
            }

            $html .= '</ul>';
        }

        $html .= '<div class="footer">Dicetak oleh '.$this->e((string) ($creator['name'] ?? 'Sistem'))
            .' pada '.$this->e((string) ($metadata['printed_at'] ?? '')).' '.BiClock::TIMEZONE
            .'. Angka ringkasan sama dengan rincian.</div></body></html>';

        $pdf = Pdf::loadHTML($html)->setPaper('a4', 'landscape')->setWarnings(false);

        return (string) $pdf->output();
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

    /**
     * @param  list<array<string, mixed>>  $details
     */
    private function detailTable(array $details): string
    {
        if ($details === []) {
            return '<p>Tidak ada transaksi pada filter ini.</p>';
        }

        $columns = [];

        foreach ($details as $row) {
            foreach (array_keys($row) as $key) {
                if (! in_array($key, $columns, true)) {
                    $columns[] = $key;
                }
            }
        }

        if (count($columns) > 18) {
            $columns = array_slice($columns, 0, 18);
        }

        $rows = [array_map(static fn (string $column): string => str_replace('_', ' ', $column), $columns)];

        foreach ($details as $row) {
            $cells = [];

            foreach ($columns as $column) {
                $cells[] = $this->formatValue($row[$column] ?? null, $column);
            }

            $rows[] = $cells;
        }

        return $this->table($rows, true, array_fill(0, count($columns), 1));
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $widths
     */
    private function table(array $rows, bool $head, array $widths = [], array $numericColumns = []): string
    {
        $html = '<table>';

        foreach ($rows as $index => $row) {
            $html .= '<tr>';

            foreach ($row as $column => $value) {
                $tag = ($head && $index === 0) ? 'th' : 'td';
                $class = in_array($column, $numericColumns, true) ? ' class="num"' : '';
                $html .= '<'.$tag.$class.'>'.$this->e($this->stringify($value)).'</'.$tag.'>';
            }

            $html .= '</tr>';
        }

        return $html.'</table>';
    }

    private function formatValue(mixed $value, string $unit): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        if (is_numeric($value) && ($unit === 'rupiah' || str_contains(strtolower($unit), 'rupiah'))) {
            return 'Rp '.number_format((float) $value, 2, ',', '.');
        }

        if (is_float($value)) {
            return rtrim(rtrim(number_format($value, 6, ',', '.'), '0'), ',');
        }

        return (string) $value;
    }

    private function stringify(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        if ($value === null) {
            return '';
        }

        return (string) $value;
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
