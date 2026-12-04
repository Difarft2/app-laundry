<?php

use App\Http\Controllers\Api\V2\OrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function (): void {
    Route::middleware('permission:bi.orders.view')->group(function (): void {
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
    });

    // Order creation / management: stores, completion, void.
    // Only Owner, Admin, Karyawan may create orders.
    Route::middleware('permission:bi.orders.manage')->group(function (): void {
        Route::post('/orders', [OrderController::class, 'store']);
        Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])
            ->middleware('permission:bi.orders.manage|bi.logistics.update');
        Route::post('/orders/{order}/void', [OrderController::class, 'void'])
            ->middleware('permission:bi.void.manage');
    });

    // Status mutation: only Karyawan may change order status (laundry contract).
    // This is separated from bi.orders.manage so that order creation is not
    // tied to status-mutation authorization.
    Route::middleware('permission:bi.orders.update-status')->group(function (): void {
        Route::post('/orders/{order}/status', [OrderController::class, 'transition']);
    });
});
