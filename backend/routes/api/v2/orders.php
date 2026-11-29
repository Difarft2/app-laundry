<?php

use App\Http\Controllers\Api\V2\OrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function (): void {
    Route::middleware('permission:bi.orders.view')->group(function (): void {
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
    });

    Route::middleware('permission:bi.orders.manage')->group(function (): void {
        Route::post('/orders', [OrderController::class, 'store']);
        Route::post('/orders/{order}/status', [OrderController::class, 'transition']);
    });

    // Kurir owns delivery confirmations through bi.logistics.update;
    // outlet/cashier staff use bi.orders.manage. Role is checked in the service.
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])
        ->middleware('permission:bi.orders.manage|bi.logistics.update');

    Route::post('/orders/{order}/void', [OrderController::class, 'void'])
        ->middleware('permission:bi.void.manage');
});
