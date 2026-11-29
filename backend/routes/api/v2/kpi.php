<?php

use App\Http\Controllers\Api\V2\BiDashboardController;
use App\Http\Controllers\Api\V2\KpiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function () {
    Route::get('/kpi/definitions', [KpiController::class, 'definitions'])
        ->middleware('permission:bi.dashboard.view')
        ->name('v2.kpi.definitions');

    Route::get('/kpi', [KpiController::class, 'index'])
        ->middleware('permission:bi.dashboard.view')
        ->name('v2.kpi.index');

    Route::get('/kpi/{code}', [KpiController::class, 'metric'])
        ->middleware('permission:bi.dashboard.view')
        ->name('v2.kpi.metric');

    Route::get('/dashboard/owner', [BiDashboardController::class, 'owner'])
        ->middleware('permission:bi.finance.view')
        ->name('v2.dashboard.owner');

    Route::get('/dashboard/operational', [BiDashboardController::class, 'operational'])
        ->middleware('permission:bi.reports.operational.view')
        ->name('v2.dashboard.operational');

    Route::get('/dashboard/courier', [BiDashboardController::class, 'courier'])
        ->middleware('permission:bi.logistics.view')
        ->name('v2.dashboard.courier');
});
