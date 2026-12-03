<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\V2\FinanceSummarySnapshot;
use App\Services\V2\Finance\FinanceSummaryService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceSummaryController extends V2Controller
{
    public function __construct(private readonly FinanceSummaryService $summaries, private readonly BiAccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.summaries.view');
        $filters = $request->validate([
            'summary_type' => ['sometimes','nullable','string','in:daily,weekly,monthly,custom'],
            'current_only' => ['sometimes','nullable','boolean'],
            'limit' => ['sometimes','nullable','integer','min:1','max:200'],
        ]);
        return $this->success($this->summaries->list($filters));
    }

    public function show(Request $request, FinanceSummarySnapshot $snapshot): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.summaries.view');
        return $this->success($this->summaries->detail($snapshot));
    }

    public function generate(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.summaries.manage');
        $data = $request->validate([
            'summary_type' => ['required','string','in:daily,weekly,monthly,custom'],
            'period_start' => ['sometimes','nullable','date_format:Y-m-d'],
            'period_end' => ['sometimes','nullable','date_format:Y-m-d','after_or_equal:period_start'],
            'from' => ['sometimes','nullable','date_format:Y-m-d'],
            'to' => ['sometimes','nullable','date_format:Y-m-d','after_or_equal:from'],
            'anchor_date' => ['sometimes','nullable','date_format:Y-m-d'],
            'reason' => ['nullable','string','max:500'],
        ]);
        $result = $this->summaries->generate($data, $this->actor($request));
        return $this->success($result, 'Ringkasan dibuat.', 201);
    }

    public function regenerate(Request $request, FinanceSummarySnapshot $snapshot): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.summaries.manage');
        $data = $request->validate(['reason' => ['required','string','max:500']]);
        $result = $this->summaries->regenerate($snapshot, $data, $this->actor($request));
        return $this->success($result, 'Ringkasan diregenerasi.');
    }
}
