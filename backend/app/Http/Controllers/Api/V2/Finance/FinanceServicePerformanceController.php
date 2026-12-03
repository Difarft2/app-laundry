<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Services\V2\Finance\ServicePerformanceService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceServicePerformanceController extends V2Controller
{
    public function __construct(private readonly ServicePerformanceService $service, private readonly BiAccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.reports.view');
        $filters = $request->validate([
            'period' => ['sometimes','string','in:daily,weekly,monthly,yearly,custom'],
            'from' => ['sometimes','nullable','date_format:Y-m-d','required_if:period,custom'],
            'to' => ['sometimes','nullable','date_format:Y-m-d','after_or_equal:from','required_if:period,custom'],
        ]);
        if (empty($filters['period'])) $filters['period'] = 'monthly';
        return $this->success($this->service->report($filters));
    }

    public function drilldown(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.reports.view');
        // MVP: return same report payload; drilldown detail can be expanded. Keep contract-compatible endpoint.
        $filters = $request->validate([
            'period' => ['sometimes','string','in:daily,weekly,monthly,yearly,custom'],
            'from' => ['sometimes','nullable','date_format:Y-m-d','required_if:period,custom'],
            'to' => ['sometimes','nullable','date_format:Y-m-d','after_or_equal:from','required_if:period,custom'],
        ]);
        if (empty($filters['period'])) $filters['period'] = 'monthly';
        $report = $this->service->report($filters);
        return $this->success([
            'period' => $report['period'],
            'summary' => $report['summary'],
            'rows' => $report['rows'],
            'data_quality' => $report['data_quality'],
            'unallocated_adjustments' => $report['unallocated_adjustments'],
        ]);
    }
}
