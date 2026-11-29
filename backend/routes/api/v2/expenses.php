<?php

use App\Http\Controllers\Api\V2\ExpenseCategoryController;
use App\Http\Controllers\Api\V2\ExpenseController;
use Illuminate\Support\Facades\Route;

Route::prefix('v2')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/expenses', [ExpenseController::class, 'index'])
        ->middleware('permission:bi.expenses.view');

    Route::post('/expenses', [ExpenseController::class, 'store'])
        ->middleware('permission:bi.expenses.create');

    Route::get('/expenses/{expense}/history', [ExpenseController::class, 'history'])
        ->middleware('permission:bi.expenses.view');

    Route::post('/expenses/{expense}/status', [ExpenseController::class, 'changeStatus'])
        ->middleware('permission:bi.expenses.manage');

    Route::post('/expenses/{expense}/correct', [ExpenseController::class, 'correct'])
        ->middleware('permission:bi.expenses.manage');

    Route::post('/expenses/{expense}/void', [ExpenseController::class, 'void'])
        ->middleware('permission:bi.expenses.manage');

    Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])
        ->middleware('permission:bi.expenses.view');

    Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])
        ->middleware('permission:bi.expense-categories.manage');
});
