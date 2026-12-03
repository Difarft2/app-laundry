<?php

use App\Http\Controllers\Api\V2\Finance\CashAccountController;
use App\Http\Controllers\Api\V2\Finance\CashReceiptController;
use App\Http\Controllers\Api\V2\Finance\CashTransferController;
use App\Http\Controllers\Api\V2\Finance\FinanceAlertController;
use App\Http\Controllers\Api\V2\Finance\FinanceCategoryController;
use App\Http\Controllers\Api\V2\Finance\FinanceControlController;
use App\Http\Controllers\Api\V2\Finance\FinanceLedgerController;
use App\Http\Controllers\Api\V2\Finance\FinanceReportController;
use App\Http\Controllers\Api\V2\Finance\FinanceServicePerformanceController;
use App\Http\Controllers\Api\V2\Finance\FinanceSummaryController;
use App\Http\Controllers\Api\V2\Finance\OpeningBalanceController;
use App\Http\Controllers\Api\V2\Finance\ExpensePaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2/finance')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/cash-accounts', [CashAccountController::class, 'index'])
        ->middleware('permission:bi.finance.transactions.view|bi.finance.cash_accounts.manage');
    Route::post('/cash-accounts', [CashAccountController::class, 'store'])
        ->middleware('permission:bi.finance.cash_accounts.manage');
    Route::patch('/cash-accounts/{cashAccount}', [CashAccountController::class, 'update'])
        ->middleware('permission:bi.finance.cash_accounts.manage');
    Route::post('/cash-accounts/{cashAccount}/opening-balance', [OpeningBalanceController::class, 'store'])
        ->middleware('permission:bi.finance.opening_balance.create');

    Route::post('/opening-balances/{openingBalance}/correct', [OpeningBalanceController::class, 'correct'])
        ->middleware('permission:bi.finance.opening_balance.correct');

    Route::get('/ledger', [FinanceLedgerController::class, 'index'])
        ->middleware('permission:bi.finance.transactions.view');

    Route::get('/transfers', [CashTransferController::class, 'index'])
        ->middleware('permission:bi.finance.transactions.view');
    Route::post('/transfers', [CashTransferController::class, 'store'])
        ->middleware('permission:bi.finance.transfer.create');

    Route::get('/cash-receipts', [CashReceiptController::class, 'index'])
        ->middleware('permission:bi.finance.transactions.view');
    Route::post('/cash-receipts', [CashReceiptController::class, 'store'])
        ->middleware('permission:bi.finance.cash_in.create');

    Route::get('/categories', [FinanceCategoryController::class, 'index'])
        ->middleware('permission:bi.finance.transactions.view|bi.finance.categories.manage|bi.finance.cash_in.create|bi.finance.cash_out.create');

    Route::get('/expenses/{expense}/payments', [ExpensePaymentController::class, 'index'])
        ->middleware('permission:bi.finance.transactions.view|bi.expenses.view');
    Route::post('/expenses/{expense}/payments', [ExpensePaymentController::class, 'store'])
        ->middleware('permission:bi.finance.expense_payment.manage');

    // P3 — Six Owner BI Menus (MVP Keuangan Inti)
    Route::prefix('p3')->middleware('permission:bi.finance.dashboard.view|bi.finance.reports.view|bi.finance.transactions.view')->group(function (): void {
        Route::get('/dashboard', [FinanceReportController::class, 'dashboard']);
        Route::get('/revenue', [FinanceReportController::class, 'revenue']);
        Route::get('/expenses', [FinanceReportController::class, 'expenses']);
        Route::get('/profit-loss', [FinanceReportController::class, 'profitLoss']);
        Route::get('/cash-flow', [FinanceReportController::class, 'cashFlow']);
        Route::get('/reports', [FinanceReportController::class, 'reports']);
        Route::get('/reports/{report}/drilldown', [FinanceReportController::class, 'drilldown']);
        Route::get('/reports/{report}/export', [FinanceReportController::class, 'export']);
        Route::get('/reports/{report}', [FinanceReportController::class, 'report']);
    });

    // P4 — Financial Controls (A1/A2/A4/A5)
    Route::prefix('p4')->group(function (): void {
        Route::get('/budgets', [FinanceControlController::class, 'listBudgets'])->middleware('permission:bi.finance.budget.view');
        Route::post('/budgets', [FinanceControlController::class, 'upsertBudget'])->middleware('permission:bi.finance.budget.manage');
        Route::get('/targets', [FinanceControlController::class, 'listTargets'])->middleware('permission:bi.finance.target.view');
        Route::post('/targets', [FinanceControlController::class, 'upsertTarget'])->middleware('permission:bi.finance.target.manage');
        Route::get('/reconciliations', [FinanceControlController::class, 'listReconciliations'])->middleware('permission:bi.finance.reconciliation.view');
        Route::post('/reconciliations', [FinanceControlController::class, 'createReconciliation'])->middleware('permission:bi.finance.reconciliation.manage');
        Route::patch('/reconciliations/{reconciliation}/status', [FinanceControlController::class, 'updateReconciliationStatus'])->middleware('permission:bi.finance.reconciliation.manage');
        Route::get('/expense-approvals', [FinanceControlController::class, 'listExpenseApprovals'])->middleware('permission:bi.finance.expense_approval.view');
        Route::post('/expense-approvals/{expense}/submit', [FinanceControlController::class, 'submitExpenseApproval'])->middleware('permission:bi.finance.expense_approval.request');
        Route::post('/expense-approvals/{approval}/decide', [FinanceControlController::class, 'decideExpenseApproval'])->middleware('permission:bi.finance.expense_approval.decide');
    });

    // P5 — Alerts, Service Performance, Periodic Summaries (MVP)
    Route::prefix('p5')->group(function (): void {
        Route::get('/alerts', [FinanceAlertController::class, 'index'])->middleware('permission:bi.finance.alerts.view');
        Route::get('/alerts/rules', [FinanceAlertController::class, 'rules'])->middleware('permission:bi.finance.alerts.view');
        Route::patch('/alerts/rules/{rule}', [FinanceAlertController::class, 'updateRule'])->middleware('permission:bi.finance.alerts.configure');
        Route::get('/alerts/{alert}', [FinanceAlertController::class, 'show'])->middleware('permission:bi.finance.alerts.view');
        Route::post('/alerts/{alert}/read', [FinanceAlertController::class, 'markRead'])->middleware('permission:bi.finance.alerts.view');
        Route::post('/alerts/{alert}/acknowledge', [FinanceAlertController::class, 'acknowledge'])->middleware('permission:bi.finance.alerts.acknowledge');
        Route::post('/alerts/{alert}/dismiss', [FinanceAlertController::class, 'dismiss'])->middleware('permission:bi.finance.alerts.dismiss');

        Route::get('/service-performance', [FinanceServicePerformanceController::class, 'index'])->middleware('permission:bi.finance.reports.view');
        Route::get('/service-performance/drilldown', [FinanceServicePerformanceController::class, 'drilldown'])->middleware('permission:bi.finance.reports.view');

        Route::get('/summaries', [FinanceSummaryController::class, 'index'])->middleware('permission:bi.finance.summaries.view');
        Route::post('/summaries/generate', [FinanceSummaryController::class, 'generate'])->middleware('permission:bi.finance.summaries.manage');
        Route::get('/summaries/{snapshot}', [FinanceSummaryController::class, 'show'])->middleware('permission:bi.finance.summaries.view');
        Route::post('/summaries/{snapshot}/regenerate', [FinanceSummaryController::class, 'regenerate'])->middleware('permission:bi.finance.summaries.manage');
    });
});
