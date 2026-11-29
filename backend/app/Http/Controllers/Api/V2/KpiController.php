<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Kpi\KpiFilterRequest;
use App\Http\Requests\Api\V2\Kpi\KpiMetricRequest;
use App\Http\Resources\Api\V2\Kpi\KpiDefinitionResource;
use App\Http\Resources\Api\V2\Kpi\KpiMetricResource;
use App\Services\V2\Kpi\KpiScopeService;
use App\Services\V2\Kpi\KpiService;
use App\Services\V2\Shared\BiClock;
use App\Services\V2\Shared\BiPeriodService;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

class KpiController extends V2Controller
{
    public function definitions(KpiService $service): JsonResponse
    {
        $definitions = [];

        foreach ($service->definitions() as $definition) {
            $definitions[$definition['code']] = KpiDefinitionResource::make($definition)->resolve();
        }

        return $this->success([
            'timezone' => BiClock::TIMEZONE,
            'count' => count($definitions),
            'definitions' => $definitions,
        ]);
    }

    public function index(
        KpiFilterRequest $request,
        KpiService $service,
        KpiScopeService $scope,
        BiPeriodService $periods
    ): JsonResponse {
        $filters = $this->scopedFilters($request->kpiFilters(), $this->actor($request), $scope);
        $metrics = $this->transform($service->all($filters));

        return $this->success([
            'period' => $this->periodMeta($filters, $periods),
            'count' => count($metrics),
            'metrics' => $metrics,
        ]);
    }

    public function metric(
        KpiMetricRequest $request,
        string $code,
        KpiService $service,
        KpiScopeService $scope,
        BiPeriodService $periods
    ): JsonResponse {
        $user = $this->actor($request);
        $scope->assertCanView($user, $request->code());

        $filters = $this->scopedFilters($request->kpiFilters(), $user, $scope);
        $filters['only'] = [$request->code()];

        try {
            $metric = $service->metric($request->code(), $filters);
        } catch (InvalidArgumentException $exception) {
            return $this->error($exception->getMessage(), 404);
        }

        return $this->success([
            'period' => $this->periodMeta($filters, $periods),
            'metric' => KpiMetricResource::make($metric)->resolve(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function scopedFilters(array $filters, \App\Models\User $user, KpiScopeService $scope): array
    {
        $allowed = $scope->codesFor($user);

        if (isset($filters['only'])) {
            $filters['only'] = array_values(array_intersect((array) $filters['only'], $allowed));
        } else {
            $filters['only'] = $allowed;
        }

        $courierId = $scope->courierScope($user);
        if ($courierId !== null) {
            $filters['courier_id'] = $courierId;
        }

        return $filters;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, array<string, mixed>>  $metrics
     * @return array<string, array<string, mixed>>
     */
    private function transform(array $metrics): array
    {
        $result = [];

        foreach ($metrics as $code => $metric) {
            $result[$code] = KpiMetricResource::make($metric)->resolve();
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function periodMeta(array $filters, BiPeriodService $periods): array
    {
        $period = $periods->resolve($filters);

        return [
            'type' => $period['period'],
            'timezone' => $period['timezone'],
            'inclusive' => true,
            'start' => $period['start']->toIso8601String(),
            'end' => $period['end']->toIso8601String(),
            'previous_start' => $period['previous_start']->toIso8601String(),
            'previous_end' => $period['previous_end']->toIso8601String(),
        ];
    }
}
