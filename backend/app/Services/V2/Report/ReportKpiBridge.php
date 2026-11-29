<?php

namespace App\Services\V2\Report;

use App\Services\V2\Kpi\KpiService;
use Illuminate\Contracts\Container\Container;
use Throwable;

/**
 * Jembatan ke definisi KPI resmi.
 *
 * KpiService diambil dari container agar definisi, filter periode, dan basis
 * uang (amount_applied / paid_at / pengeluaran berlaku) tetap satu sumber
 * dengan dashboard. Jika modul KPI belum terdaftar, laporan tetap memakai
 * agregasi dari query rincian yang identik.
 */
final class ReportKpiBridge
{
    public function __construct(private readonly Container $container)
    {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $codes
     * @return array<string, array<string, mixed>>
     */
    public function values(array $filters, array $codes): array
    {
        $available = $this->container->bound(KpiService::class) || class_exists(KpiService::class);

        if (! $available) {
            return [];
        }

        try {
            /** @var KpiService $service */
            $service = $this->container->make(KpiService::class);
            $values = $service->all($filters);
        } catch (Throwable) {
            return [];
        }

        if (! is_array($values)) {
            $values = [];
        }

        foreach ($codes as $code) {
            if (array_key_exists($code, $values)) {
                continue;
            }

            try {
                $single = $service->metric($code, $filters);
            } catch (Throwable) {
                continue;
            }

            if (is_array($single)) {
                $values[$code] = $single;
            }
        }

        return $values;
    }

    /**
     * @param  array<string, array<string, mixed>>  $values
     */
    public function has(array $values, string $code): bool
    {
        return isset($values[$code]) && is_array($values[$code]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $values
     */
    public function value(array $values, string $code): ?float
    {
        if (! $this->has($values, $code)) {
            return null;
        }

        $value = $values[$code]['value'] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $values
     * @return array<string, mixed>
     */
    public function meta(array $values, string $code): array
    {
        if (! $this->has($values, $code)) {
            return [];
        }

        $entry = $values[$code];
        $meta = [];

        foreach (['unit', 'status', 'numerator', 'denominator'] as $key) {
            if (array_key_exists($key, $entry)) {
                $meta['kpi_'.$key] = $entry[$key];
            }
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $reportEntry
     * @param  array<string, mixed>  $kpiEntry
     */
    public function compatible(array $reportEntry, array $kpiEntry): bool
    {
        $unit = $this->normalizeUnit($reportEntry['unit'] ?? '');
        $kpiUnit = $this->normalizeUnit($kpiEntry['unit'] ?? '');

        if ($unit === '' || $kpiUnit === '') {
            return false;
        }

        return $this->family($unit) === $this->family($kpiUnit)
            || ($this->family($unit) === null && $this->family($kpiUnit) === null && $unit === $kpiUnit);
    }

    private function normalizeUnit(mixed $value): string
    {
        return strtolower(trim((string) $value));
    }

    /**
     * A report summary may only be replaced by a KPI of the same measurement
     * family. In particular, a rupiah KPI can never override a count entry.
     */
    private function family(string $unit): ?string
    {
        return match (true) {
            in_array($unit, ['rupiah', 'rp', 'money', 'currency'], true) => 'rupiah',
            $unit === 'count' => 'count',
            in_array($unit, ['percent', '%'], true) => 'percent',
            in_array($unit, ['rasio', 'ratio'], true) => 'ratio',
            $unit === 'jam' => 'jam',
            $unit === 'menit' => 'menit',
            in_array($unit, ['quantity', 'kuantitas'], true) => 'quantity',
            default => null,
        };
    }
}
