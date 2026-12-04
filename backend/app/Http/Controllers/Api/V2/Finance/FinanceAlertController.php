<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\V2\FinanceAlert;
use App\Models\V2\FinanceAlertRule;
use App\Services\V2\Finance\AlertService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceAlertController extends V2Controller
{
    public function __construct(private readonly AlertService $alerts, private readonly BiAccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.alerts.view');
        $filters = $request->validate([
            'condition_status' => ['sometimes','nullable','string','in:active,acknowledged,resolved,dismissed'],
            'category' => ['sometimes','nullable','string','max:50'],
            'priority' => ['sometimes','nullable','string','in:low,medium,high,critical'],
            'rule_key' => ['sometimes','nullable','string','max:80'],
            'period_key' => ['sometimes','nullable','string','max:80'],
            'entity_type' => ['sometimes','nullable','string','max:80'],
            'read_state' => ['sometimes','nullable','string','in:read,unread'],
            'limit' => ['sometimes','nullable','integer','min:1','max:200'],
        ]);
        return $this->success($this->alerts->list($filters, $this->actor($request)));
    }

    public function show(Request $request, FinanceAlert $alert): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.alerts.view');
        return $this->success($this->alerts->detail($alert, $this->actor($request)));
    }

    public function markRead(Request $request, FinanceAlert $alert): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.alerts.view');
        return $this->success($this->alerts->markRead($alert, $this->actor($request)), 'Alert ditandai dibaca.');
    }

    public function acknowledge(Request $request, FinanceAlert $alert): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.alerts.acknowledge');
        $data = $request->validate(['reason' => ['nullable','string','max:500']]);
        $result = $this->alerts->acknowledge($alert, $this->actor($request), $data['reason'] ?? null);
        return $this->success($this->alerts->detail($result, $this->actor($request)), 'Alert diakui.');
    }

    public function dismiss(Request $request, FinanceAlert $alert): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.alerts.dismiss');
        $data = $request->validate(['reason' => ['nullable','string','max:500']]);
        $result = $this->alerts->dismiss($alert, $this->actor($request), $data['reason'] ?? null);
        return $this->success($this->alerts->detail($result, $this->actor($request)), 'Alert disembunyikan.');
    }

    public function rules(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.alerts.view');
        return $this->success($this->alerts->listRules());
    }

    public function updateRule(Request $request, FinanceAlertRule $rule): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.alerts.configure');
        $data = $request->validate([
            'is_enabled' => ['sometimes','boolean'],
            'default_priority' => ['sometimes','string','in:low,medium,high,critical'],
            'config' => ['sometimes','nullable','array'],
            'description' => ['sometimes','nullable','string','max:500'],
            'reason' => ['nullable','string','max:500'],
        ]);
        $result = $this->alerts->updateRule($rule, $data, $this->actor($request));
        return $this->success($result, 'Rule alert diperbarui.');
    }
}
