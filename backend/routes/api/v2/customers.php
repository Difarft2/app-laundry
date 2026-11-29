<?php

use App\Http\Controllers\Api\V2\CustomerController;
use App\Http\Controllers\Api\V2\CustomerMappingReviewController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function (): void {
    Route::prefix('customers')->group(function (): void {
        Route::middleware('permission:bi.customers.review')->group(function (): void {
            Route::get('/mapping-reviews', [CustomerMappingReviewController::class, 'index']);
            Route::post('/mapping-reviews/{review}/review', [CustomerMappingReviewController::class, 'review'])
                ->whereNumber('review');
        });

        Route::middleware('permission:bi.customers.view')->group(function (): void {
            Route::get('/', [CustomerController::class, 'index']);
            Route::get('/{customer}', [CustomerController::class, 'show'])->whereNumber('customer');
        });

        Route::middleware('permission:bi.customers.manage')->group(function (): void {
            Route::post('/', [CustomerController::class, 'store']);
        });
    });
});
