<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\V2\CashAccount;
use App\Models\V2\CashAccountOpeningBalance;
use App\Services\V2\Finance\OpeningBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OpeningBalanceController extends V2Controller
{
    public function __construct(private readonly OpeningBalanceService $openingBalances)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return $this->success($this->openingBalances->list($request->query('cash_account_id'), $request->query('status')));
    }

    public function store(Request $request, CashAccount $cashAccount): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
            'effective_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
            'evidence_ref' => ['nullable', 'string', 'max:255'],
        ]);

        $record = $this->openingBalances->create($cashAccount, $data, $this->actor($request));

        return $this->success($record, 'Saldo awal dicatat.', 201);
    }

    public function correct(Request $request, CashAccountOpeningBalance $openingBalance): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
            'effective_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:500'],
            'evidence_ref' => ['nullable', 'string', 'max:255'],
        ]);

        $record = $this->openingBalances->correct($openingBalance, $data, $this->actor($request));

        return $this->success($record, 'Saldo awal dikoreksi.');
    }
}
