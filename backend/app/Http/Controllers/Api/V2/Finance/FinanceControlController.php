<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\Pengeluaran;
use App\Models\V2\FinanceExpenseApproval;
use App\Models\V2\FinanceReconciliation;
use App\Services\V2\Finance\FinanceBudgetService;
use App\Services\V2\Finance\FinanceExpenseApprovalService;
use App\Services\V2\Finance\FinanceReconciliationService;
use App\Services\V2\Finance\FinanceTargetService;
use App\Services\V2\Shared\BiAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceControlController extends V2Controller
{
    public function __construct(
        private readonly FinanceBudgetService $budgets,
        private readonly FinanceTargetService $targets,
        private readonly FinanceReconciliationService $reconciliations,
        private readonly FinanceExpenseApprovalService $approvals,
        private readonly BiAccessService $access,
    ) {}

    public function listBudgets(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.budget.view');
        return $this->success($this->budgets->list($request->query('period_month')));
    }

    public function upsertBudget(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.budget.manage');
        $data = $request->validate([
            'period_month' => ['required','string','regex:/^\d{4}-\d{2}$/'],
            'category_id' => ['nullable','integer'],
            'category_name' => ['required','string','max:150'],
            'amount' => ['required','numeric','min:0'],
            'warning_threshold_percent' => ['nullable','numeric','min:0','max:1000'],
            'notes' => ['nullable','string'],
            'reason' => ['nullable','string','max:500'],
            'status' => ['nullable','string','in:active,inactive'],
        ]);
        $budget = $this->budgets->upsert($data, $this->actor($request));
        return $this->success($this->budgets->serialize($budget->load('revisions')), 'Anggaran disimpan.');
    }

    public function listTargets(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.target.view');
        return $this->success($this->targets->list($request->query('period_month')));
    }

    public function upsertTarget(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.target.manage');
        $data = $request->validate([
            'period_month' => ['required','string','regex:/^\d{4}-\d{2}$/'],
            'target_pendapatan_jasa' => ['required','numeric','min:0'],
            'target_pendapatan_bersih' => ['required','numeric','min:0'],
            'target_laba_bersih' => ['required','numeric','min:0'],
            'notes' => ['nullable','string'],
            'reason' => ['nullable','string','max:500'],
            'status' => ['nullable','string','in:active,inactive'],
        ]);
        $target = $this->targets->upsert($data, $this->actor($request));
        return $this->success($this->targets->serialize($target->load('revisions')), 'Target disimpan.');
    }

    public function listReconciliations(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.reconciliation.view');
        return $this->success($this->reconciliations->list($request->only(['cash_account_id','scope','status'])));
    }

    public function createReconciliation(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.reconciliation.manage');
        $data = $request->validate([
            'cash_account_id' => ['nullable','integer','exists:cash_accounts,id_cash_account'],
            'scope' => ['required','string','in:cash_daily,bank_weekly,ewallet_weekly,overall_monthly,ad_hoc'],
            'period_start' => ['required','date_format:Y-m-d'],
            'period_end' => ['required','date_format:Y-m-d','after_or_equal:period_start'],
            'actual_balance' => ['required','numeric'],
            'reason' => ['nullable','string'],
            'notes' => ['nullable','string'],
            'evidence_ref' => ['nullable','string','max:255'],
        ]);
        $rec = $this->reconciliations->create($data, $this->actor($request));
        return $this->success($this->reconciliations->serialize($rec), 'Rekonsiliasi dibuat.', 201);
    }

    public function updateReconciliationStatus(Request $request, FinanceReconciliation $reconciliation): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.reconciliation.manage');
        $data = $request->validate([
            'status' => ['required','string','in:open,investigated,resolved,acknowledged'],
            'reason' => ['nullable','string'],
            'notes' => ['nullable','string'],
            'correction_ref' => ['nullable','string','max:255'],
        ]);
        $rec = $this->reconciliations->updateStatus($reconciliation, $data, $this->actor($request));
        return $this->success($this->reconciliations->serialize($rec), 'Status rekonsiliasi diperbarui.');
    }

    public function listExpenseApprovals(Request $request): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.expense_approval.view');
        return $this->success($this->approvals->list($request->only(['status'])));
    }

    public function submitExpenseApproval(Request $request, Pengeluaran $expense): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.expense_approval.request');
        $data = $request->validate(['reason' => ['nullable','string','max:500'], 'evidence_ref' => ['nullable','string','max:255']]);
        $approval = $this->approvals->submit($expense, $data, $this->actor($request));
        return $this->success($this->approvals->serialize($approval), 'Pengajuan persetujuan pengeluaran disimpan.', 201);
    }

    public function decideExpenseApproval(Request $request, FinanceExpenseApproval $approval): JsonResponse
    {
        $this->access->allow($this->actor($request), 'bi.finance.expense_approval.decide');
        $data = $request->validate([
            'decision' => ['required','string','in:approved,rejected,revision_requested'],
            'reason' => ['nullable','string','max:500'],
        ]);
        $result = $this->approvals->decide($approval, $data['decision'], $data, $this->actor($request));
        return $this->success($this->approvals->serialize($result), 'Keputusan persetujuan pengeluaran disimpan.');
    }
}
