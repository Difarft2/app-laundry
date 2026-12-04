<?php

use App\Http\Controllers\Api\V2\LogisticsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/tasks', [LogisticsController::class, 'index'])
        ->middleware('permission:bi.logistics.view');

    Route::post('/tasks', [LogisticsController::class, 'store'])
        ->middleware('permission:bi.logistics.manage');

    Route::get('/tasks/{task}', [LogisticsController::class, 'show'])
        ->middleware('permission:bi.logistics.view');

    Route::post('/tasks/{task}/verify', [LogisticsController::class, 'verify'])
        ->middleware('permission:bi.logistics.update');

    Route::post('/tasks/{task}/assign', [LogisticsController::class, 'assign'])
        ->middleware('permission:bi.logistics.manage');

    // Status mutation: only Karyawan and Kurir may update task status.
    // This is separated from bi.logistics.update so that assignment/verification/
    // void remain accessible to outlet staff per the approved matrix.
    Route::post('/tasks/{task}/status', [LogisticsController::class, 'updateStatus'])
        ->middleware('permission:bi.delivery.update-status');

    Route::post('/tasks/{task}/link-order', [LogisticsController::class, 'linkOrder'])
        ->middleware('permission:bi.logistics.manage');

    Route::post('/tasks/{task}/void', [LogisticsController::class, 'void'])
        ->middleware('permission:bi.logistics.manage');
});
