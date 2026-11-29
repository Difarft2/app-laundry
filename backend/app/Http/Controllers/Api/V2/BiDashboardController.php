<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\Kpi\KpiFilterRequest;
use App\Http\Resources\Api\V2\Kpi\KpiDashboardResource;
use App\Http\Resources\Api\V2\Kpi\KpiMetricResource;
use App\Models\User;
use App\Services\V2\Kpi\KpiScopeService;
use App\Services\V2\Kpi\KpiService;
use App\Services\V2\Shared\BiPeriodService;
use Illuminate\Http\JsonResponse;

class BiDashboardController extends V2Controller
{
    public function owner(
        KpiFilterRequest $request,
        KpiService $service,
        KpiScopeService $scope,
        BiPeriodService $periods
    ): JsonResponse {
        $user = $this->actor($request);
        $scope->assertFinancial($user);

        return $this->dashboard($request, $service, $scope, $periods, $user, 'owner', $scope->codesFor($user));
    }

    public function operational(
        KpiFilterRequest $request,
        KpiService $service,
        KpiScopeService $scope,
        BiPeriodService $periods
    ): JsonResponse {
        $user = $this->actor($request);
        $scope->assertOperational($user);

        return $this->dashboard($request, $service, $scope, $periods, $user, 'operational', $scope->operationalCodes());
    }

    public function courier(
        KpiFilterRequest $request,
        KpiService $service,
        KpiScopeService $scope,
        BiPeriodService $periods
    ): JsonResponse {
        $user = $this->actor($request);
        $scope->assertLogistics($user);

        return $this->dashboard($request, $service, $scope, $periods, $user, 'courier', $scope->courierCodes());
    }

    /**
     * @param  list<string>  $codes
     */
    private function dashboard(
        KpiFilterRequest $request,
        KpiService $service,
        KpiScopeService $scope,
        BiPeriodService $periods,
        User $user,
        string $scopeName,
        array $codes
    ): JsonResponse {
        $filters = $request->kpiFilters();
        $filters['only'] = $codes;

        $courierId = $scope->courierScope($user);
        if ($scopeName === 'courier' || $courierId !== null) {
            $filters['courier_id'] = $courierId ?? (int) $user->getKey();
        }

        $metrics = [];
        foreach ($service->all($filters) as $code => $metric) {
            $metrics[$code] = KpiMetricResource::make($metric)->resolve();
        }

        $groups = [];
        foreach ($metrics as $code => $metric) {
            $groups[$metric['group']][$code] = $metric;
        }

        $period = $periods->resolve($filters);

        $data = [
            'scope' => $scopeName,
            'scope_detail' => [
                'role' => $user->getRoleNames()->first(),
                'courier_id' => $filters['courier_id'] ?? null,
            ],
            'period' => [
                'type' => $period['period'],
                'timezone' => $period['timezone'],
                'inclusive' => true,
                'start' => $period['start']->toIso8601String(),
                'end' => $period['end']->toIso8601String(),
                'previous_start' => $period['previous_start']->toIso8601String(),
                'previous_end' => $period['previous_end']->toIso8601String(),
            ],
            'groups' => $groups,
            'metrics' => $metrics,
        ];

        return $this->success(KpiDashboardResource::make($data)->resolve());
    }
}
