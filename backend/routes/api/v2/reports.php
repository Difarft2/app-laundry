<?php

use App\Http\Controllers\Api\V2\ExportController;
use App\Http\Controllers\Api\V2\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function (): void {
    // Karyawan boleh membuka laporan operasional; controller membatasi
    // laporan keuangan/pelanggan/audit sesuai definisi hak aksesnya.
    Route::middleware('permission:bi.reports.operational.view')->group(function (): void {
        Route::get('/reports', [ReportController::class, 'index']);

        Route::get('/reports/{report}/drilldown', [ReportController::class, 'drilldown'])
            ->where('report', 'RPT-[0-9]{2}');

        Route::get('/reports/{report}', [ReportController::class, 'show'])
            ->where('report', 'RPT-[0-9]{2}');
    });

    // Ekspor hanya untuk Owner/Admin dengan bi.export (dicek ulang di controller).
    Route::middleware('permission:bi.export')->group(function (): void {
        Route::get('/reports/{report}/export', [ExportController::class, 'download'])
            ->where('report', 'RPT-[0-9]{2}');
    });
});
