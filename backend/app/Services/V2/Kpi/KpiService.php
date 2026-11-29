<?php

namespace App\Services\V2\Kpi;

use App\Services\V2\Report\VoidRegisterService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiNumberService;
use App\Services\V2\Shared\BiPeriodService;
use App\Services\V2\Shared\DiscountAllocator;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * V2 KPI facade. Every result carries code, value, unit, numerator,
 * denominator and a readiness status; comparisons use the previous period
 * resolved by BiPeriodService.
 */
final class KpiService
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $definitionCache = null;

    public function __construct(
        private readonly BiPeriodService $periods,
        private readonly BiClock $clock,
        private readonly BiNumberService $numbers,
        private readonly DiscountAllocator $allocator,
        private readonly VoidRegisterService $voidRegister
    ) {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return $this->definitionCache ??= KpiDefinitions::all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array<string, mixed>>  keyed by KPI code
     */
    public function all(array $filters): array
    {
        $codes = $this->requestedCodes($filters);
        $compare = $this->wantsComparison($filters);
        $period = $this->periods->resolve($filters);
        $window = $period + ['reference_at' => $this->clock->now()];

        $current = new KpiSnapshot($window, $filters, $this->periods, $this->numbers, $this->allocator, $this->voidRegister);
        $previous = $compare ? $this->previousSnapshot($period, $filters) : null;

        $results = [];

        foreach ($codes as $code) {
            $results[$code] = $this->makeResult($code, $current, $window, $previous);
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function metric(string $code, array $filters): array
    {
        $code = strtoupper(trim($code));

        if (! isset($this->definitions()[$code])) {
            throw new InvalidArgumentException("KPI {$code} tidak ditemukan.");
        }

        $compare = $this->wantsComparison($filters);
        $period = $this->periods->resolve($filters);
        $window = $period + ['reference_at' => $this->clock->now()];

        $current = new KpiSnapshot($window, $filters, $this->periods, $this->numbers, $this->allocator, $this->voidRegister);
        $previous = $compare ? $this->previousSnapshot($period, $filters) : null;

        return $this->makeResult($code, $current, $window, $previous);
    }

    /**
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $filters
     */
    private function previousSnapshot(array $period, array $filters): array
    {
        /** @var CarbonImmutable $start */
        $start = $period['previous_start'];
        /** @var CarbonImmutable $end */
        $end = $period['previous_end'];

        $previousPeriod = $this->periods->resolve([
            'period' => 'custom',
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
        ]);

        return [
            'snapshot' => new KpiSnapshot(
                $previousPeriod + ['reference_at' => $end],
                $filters,
                $this->periods,
                $this->numbers,
                $this->allocator,
                $this->voidRegister
            ),
            'period' => [
                'type' => $previousPeriod['period'],
                'start' => $previousPeriod['start']->toIso8601String(),
                'end' => $previousPeriod['end']->toIso8601String(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $window
     * @param  array{snapshot: KpiSnapshot, period: array<string, mixed>}|null  $previous
     * @return array<string, mixed>
     */
    private function makeResult(string $code, KpiSnapshot $snapshot, array $window, ?array $previous): array
    {
        $definition = $this->definitions()[$code];
        $raw = $snapshot->compute($code);
        $extra = $raw['extra'] ?? [];

        $result = [
            'code' => $code,
            'label' => $definition['label'],
            'group' => $definition['group'],
            'unit' => $definition['unit'],
            'value' => $raw['value'],
            'numerator' => $raw['numerator'],
            'denominator' => $raw['denominator'],
            'status' => $this->status($code, $raw, $window, $snapshot),
            'period' => [
                'type' => $window['period'],
                'timezone' => $window['timezone'],
                'start' => $window['start']->toIso8601String(),
                'end' => $window['end']->toIso8601String(),
                'inclusive' => true,
            ],
            'extra' => $extra,
            'readiness' => $definition['readiness'],
        ];

        if ($previous !== null) {
            $previousRaw = $previous['snapshot']->compute($code);
            $previousValue = $previousRaw['value'];
            $result['previous_value'] = $previousValue;
            $result['previous'] = $previousValue;
            $result['previous_numerator'] = $previousRaw['numerator'];
            $result['previous_denominator'] = $previousRaw['denominator'];
            $result['change'] = $raw['value'] === null || $previousValue === null
                ? null
                : $this->numbers->money((float) $raw['value'] - (float) $previousValue);
            $result['change_percent'] = $raw['value'] === null
                || $previousValue === null
                || (float) $previousValue == 0.0
                ? null
                : $this->numbers->money(((float) $raw['value'] - (float) $previousValue) / abs((float) $previousValue) * 100);
            $result['previous_period'] = $previous['period'];
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $window
     */
    private function status(string $code, array $raw, array $window, KpiSnapshot $snapshot): string
    {
        // Specific readiness rules take precedence for unfinished cohorts.
        if ($code === 'C-05' && ! $window['cohort_observation_complete']) {
            return 'Belum final';
        }

        if ($raw['value'] === null && (float) $raw['denominator'] == 0.0) {
            return 'Belum dapat dihitung';
        }

        if (str_starts_with($code, 'C-')) {
            if ($snapshot->pendingMappingReviews > 0) {
                return 'Belum final';
            }

            if ($snapshot->hasUnmappedOrders) {
                return 'Sebagian';
            }
        }

        return $this->definitions()[$code]['readiness'] === 'Siap' ? 'ok' : 'Sebagian';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private function requestedCodes(array $filters): array
    {
        $codes = KpiDefinitions::codes();

        if (isset($filters['group']) && in_array($filters['group'], KpiDefinitions::GROUPS, true)) {
            $codes = KpiDefinitions::codesForGroup((string) $filters['group']);
        }

        if (isset($filters['only'])) {
            $only = array_map('strtoupper', (array) $filters['only']);
            $codes = array_values(array_filter(
                $codes,
                static fn (string $code): bool => in_array($code, $only, true)
            ));
        }

        return $codes;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function wantsComparison(array $filters): bool
    {
        foreach (['compare', 'comparison', 'with_comparison'] as $key) {
            if (array_key_exists($key, $filters)) {
                return filter_var($filters[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return false;
    }
}
