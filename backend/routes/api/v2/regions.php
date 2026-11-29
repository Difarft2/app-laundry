<?php

use App\Http\Controllers\Api\V2\RegionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function (): void {
    Route::prefix('regions')->group(function (): void {
        Route::middleware('permission:bi.regions.view')->group(function (): void {
            Route::get('/', [RegionController::class, 'index']);
            Route::get('/lookup', [RegionController::class, 'lookup']);
            Route::get('/{region}', [RegionController::class, 'show'])->whereNumber('region');
        });

        Route::middleware('permission:bi.regions.manage')->group(function (): void {
            Route::post('/import', [RegionController::class, 'import']);
        });
    });
});
