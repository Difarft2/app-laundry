<?php

use App\Http\Controllers\Api\V2\PaymentAttemptController;
use App\Http\Controllers\Api\V2\PaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function () {
    Route::prefix('payments')->group(function () {
        Route::get('/', [PaymentController::class, 'index'])
            ->middleware('permission:bi.payments.view');

        Route::get('/attempts/{order}', [PaymentAttemptController::class, 'attempts'])
            ->middleware('permission:bi.payments.view');

        Route::post('/expire-due', [PaymentAttemptController::class, 'expireDue'])
            ->middleware(['permission:bi.payments.create', 'throttle:60,1']);

        Route::post('/', [PaymentController::class, 'store'])
            ->middleware('permission:bi.payments.create');

        Route::post('/{payment}/verify', [PaymentController::class, 'verify'])
            ->middleware('permission:bi.payments.verify');

        Route::post('/{payment}/reject', [PaymentController::class, 'reject'])
            ->middleware('permission:bi.payments.verify');

        Route::post('/{payment}/expire', [PaymentController::class, 'expire'])
            ->middleware('permission:bi.payments.create');

        Route::post('/{payment}/reopen', [PaymentController::class, 'reopen'])
            ->middleware('permission:bi.payments.reopen');

        Route::post('/{payment}/retry', [PaymentAttemptController::class, 'retry'])
            ->middleware('permission:bi.payments.create');

        Route::get('/{payment}/history', [PaymentAttemptController::class, 'history'])
            ->middleware('permission:bi.payments.view');
    });
});
