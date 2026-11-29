<?php

use App\Http\Controllers\Api\V2\AuditController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware(['auth:sanctum', 'permission:bi.audit.view'])->group(function (): void {
    Route::get('/audit', [AuditController::class, 'index']);
    Route::get('/audit/payment-attempts', [AuditController::class, 'paymentAttempts']);
    Route::get('/audit/expense-status', [AuditController::class, 'expenseStatus']);
    Route::get('/audit/refunds', [AuditController::class, 'refunds']);
    Route::get('/audit/void', [AuditController::class, 'void']);
});
