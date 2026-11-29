<?php

namespace App\Services\V2\Report;

use App\Models\User;
use App\Services\V2\Shared\BiClock;

/**
 * Modul laporan V2.
 *
 * Ringkasan dan rincian berasal dari satu query/filter yang sama. Nilai KPI
 * resmi diambil dari KpiService melalui container, lalu dicocokkan dengan
 * agregasi rincian agar drill-down, PDF, dan Excel menampilkan angka identik.
 */
final class ReportService
{
    /**
     * KPI yang benar-benar sejajar dengan grain rincian laporan.
     * KPI lain tetap dicantumkan sebagai referensi, tetapi tidak menggantikan
     * angka yang diagregasi dari rincian laporan.
     *
     * @var array<string, list<string>>
     */
    private const KPI_OVERRIDABLE = [
        'RPT-01' => ['F-04', 'F-05', 'F-06', 'F-11', 'F-12'],
        'RPT-02' => ['F-01', 'F-02', 'F-03', 'F-04', 'F-09', 'F-10'],
        'RPT-03' => ['F-04', 'F-09', 'F-10'],
        'RPT-04' => ['F-13', 'F-21'],
        'RPT-05' => ['D-01', 'D-02', 'D-03', 'D-04', 'D-05', 'F-01', 'F-03', 'S-09'],
        'RPT-06' => ['F-11', 'F-22', 'R-01', 'R-02'],
        // S-03 is grouped per layanan/satuan, so its value cannot replace the
        // aggregate of the report rows without breaking drill-down parity.
        'RPT-07' => ['S-01', 'S-04', 'S-05', 'S-06'],
        'RPT-08' => ['C-01', 'C-02', 'C-03', 'C-04', 'C-05', 'C-06', 'C-07'],
        'RPT-09' => ['L-04', 'L-05', 'L-06', 'L-07', 'L-08', 'L-10', 'L-12'],
        'RPT-10' => ['O-01', 'O-02', 'O-03', 'O-04', 'O-08', 'O-09', 'O-12'],
        'RPT-11' => ['F-04', 'F-11', 'F-12', 'F-13', 'F-14', 'F-22'],
        'RPT-12' => [],
        'RPT-13' => ['F-04', 'F-19', 'F-20'],
        'RPT-14' => ['F-13', 'F-21'],
    ];

    public function __construct(
        private readonly ReportDefinitionCatalog $catalog,
        private readonly ReportDataset $dataset,
        private readonly ReportKpiBridge $kpi,
        private readonly BiClock $clock,
    ) {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return $this->catalog->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function definition(string $reportId): ?array
    {
        return $this->catalog->all()[$reportId] ?? null;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function data(string $reportId, array $filters): array
    {
        $definition = $this->catalog->find($reportId);
        $creator = $this->creator($filters);
        unset($filters['creator']);

        $result = $this->dataset->build($reportId, $filters);
        $kpiFilters = $result['filters'];

        $codes = [];

        foreach ($result['summary'] as $entry) {
            if (isset($entry['kpi']) && is_string($entry['kpi'])) {
                $codes[] = $entry['kpi'];
            }
        }

        foreach ($definition['kpis'] ?? [] as $code) {
            $codes[] = (string) $code;
        }

        $codes = array_values(array_unique($codes));
        $canUseKpiValues = $this->kpiFiltersAreShared($kpiFilters);
        $kpiFilters['only'] = $codes;
        $kpis = $this->kpi->values($kpiFilters, $codes);
        $summary = $this->mergeKpi($reportId, $result['summary'], $kpis, $canUseKpiValues);
        $printedAt = $this->clock->now();

        return [
            'metadata' => [
                'report_id' => $reportId,
                'report_name' => $definition['name'],
                'title' => $definition['name'],
                'description' => $definition['description'],
                'period' => $result['period'],
                'filters' => $result['filters'],
                'filter_definitions' => $definition['filters'],
                'printed_at' => $printedAt->format('Y-m-d H:i:s'),
                'printed_at_iso' => $printedAt->toIso8601String(),
                'timezone' => BiClock::TIMEZONE,
                'creator' => $creator,
                'definitions' => $definition['definitions'],
                'kpis' => $codes,
            ],
            'filters' => $result['filters'],
            'summary' => $summary,
            'details' => $result['rows'],
            'drilldown' => [
                'url' => $definition['drilldown']['route'],
                'method' => 'GET',
                'parameters' => $this->drilldownParameters($reportId, $result),
                'targets' => $definition['drilldown']['targets'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function drilldown(string $reportId, array $filters): array
    {
        $data = $this->data($reportId, $filters);

        return [
            'metadata' => $data['metadata'],
            'summary' => $data['summary'],
            'details' => $data['details'],
            'drilldown' => $data['drilldown'],
        ];
    }

    /**
     * KPI dapat dipakai sebagai angka ringkasan hanya ketika filternya juga
     * dipahami KpiService. Untuk filter laporan tambahan (metode, status,
     * kategori, kohort, dan sebagainya) angka tetap berasal dari query rincian
     * yang sama; nilai KPI hanya dicantumkan sebagai referensi.
     *
     * @param  array<string, mixed>  $filters
     */
    private function kpiFiltersAreShared(array $filters): bool
    {
        $shared = [
            'period', 'from', 'to', 'timezone', 'courier_id', 'metrik',
            'group', 'only', 'compare', 'comparison', 'with_comparison',
        ];

        foreach (array_keys($filters) as $key) {
            if (! in_array($key, $shared, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, array<string, mixed>>  $summary
     * @param  array<string, array<string, mixed>>  $kpis
     * @return array<string, array<string, mixed>>
     */
    private function mergeKpi(string $reportId, array $summary, array $kpis, bool $useKpiValues): array
    {
        $overridable = self::KPI_OVERRIDABLE[$reportId] ?? [];
        $useKpiValues = $useKpiValues && $overridable !== [];

        foreach ($summary as $key => &$entry) {
            $code = $entry['kpi'] ?? null;

            if (! is_string($code) || ! $this->kpi->has($kpis, $code)) {
                $entry['source'] ??= 'Detail laporan';

                continue;
            }

            $kpiEntry = $kpis[$code];
            $value = $this->kpi->value($kpis, $code);
            $entry = array_merge($entry, $this->kpi->meta($kpis, $code));

            if (! $useKpiValues || ! in_array($code, $overridable, true) ||
                $value === null || ! $this->kpi->compatible($entry, $kpiEntry)) {
                $entry['kpi_reference'] = $kpiEntry;
                $entry['source'] = 'Detail laporan';

                continue;
            }

            $entry['value'] = $entry['unit'] === 'rupiah' ? round($value, 2) : $value;
            $entry['source'] = 'KPI '.$code;
        }
        unset($entry);

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{id: int|string|null, name: string}
     */
    private function creator(array $filters): array
    {
        $creator = $filters['creator'] ?? null;

        if ($creator instanceof User) {
            return ['id' => $creator->getKey(), 'name' => (string) $creator->name];
        }

        if (is_array($creator)) {
            return [
                'id' => $creator['id'] ?? null,
                'name' => (string) ($creator['name'] ?? 'Sistem'),
            ];
        }

        if (is_object($creator) && isset($creator->id)) {
            return ['id' => $creator->id, 'name' => (string) ($creator->name ?? 'Sistem')];
        }

        if (is_string($creator) && $creator !== '') {
            return ['id' => null, 'name' => $creator];
        }

        return ['id' => null, 'name' => 'Sistem'];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function drilldownParameters(string $reportId, array $result): array
    {
        $period = $result['period'];

        return array_merge($result['filters'], [
            'report_id' => $reportId,
            'report' => $reportId,
            'period_start' => $period['start'],
            'period_end' => $period['end'],
            'timezone' => $period['timezone'],
        ]);
    }
}
