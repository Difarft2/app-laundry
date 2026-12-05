<?php

use App\Http\Controllers\Api\V2\RefundController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function () {
    Route::prefix('refunds')->group(function () {
        Route::get('/', [RefundController::class, 'index'])
            ->middleware('permission:bi.refunds.view');

        Route::get('/remaining', [RefundController::class, 'remaining'])
            ->middleware('permission:bi.refunds.view');

        Route::get('/cash-accounts', [RefundController::class, 'cashAccounts'])
            ->middleware('permission:bi.refunds.pay');

        Route::post('/', [RefundController::class, 'store'])
            ->middleware('permission:bi.refunds.request');

        Route::post('/{refund}/approve', [RefundController::class, 'approve'])
            ->middleware('permission:bi.refunds.approve');

        Route::post('/{refund}/reject', [RefundController::class, 'reject'])
            ->middleware('permission:bi.refunds.reject');

        Route::post('/{refund}/pay', [RefundController::class, 'pay'])
            ->middleware('permission:bi.refunds.pay');

        Route::post('/{refund}/void', [RefundController::class, 'void'])
            ->middleware('permission:bi.refunds.void');
    });
});
