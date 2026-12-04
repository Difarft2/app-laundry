<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\V2\CashLedgerEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceLedgerController extends V2Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = CashLedgerEntry::query()
            ->with(['account', 'category'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id_ledger_entry');

        if ($request->filled('cash_account_id')) {
            $query->where('cash_account_id', (int) $request->integer('cash_account_id'));
        }
        if ($request->filled('entry_type')) {
            $query->where('entry_type', (string) $request->string('entry_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        }

        return $this->success($query->paginate(min((int) $request->integer('per_page', 20), 100)));
    }
}
