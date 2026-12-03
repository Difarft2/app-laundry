<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\V2\CashTransfer;
use App\Services\V2\Finance\CashTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashTransferController extends V2Controller
{
    public function __construct(private readonly CashTransferService $transfers)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = CashTransfer::query()->with(['fromAccount', 'toAccount'])->orderByDesc('occurred_at')->orderByDesc('id_transfer');
        if ($request->filled('cash_account_id')) {
            $accountId = (int) $request->integer('cash_account_id');
            $query->where(function ($q) use ($accountId): void {
                $q->where('from_account_id', $accountId)->orWhere('to_account_id', $accountId);
            });
        }

        return $this->success($query->paginate(min((int) $request->integer('per_page', 20), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from_account_id' => ['required', 'integer', 'exists:cash_accounts,id_cash_account'],
            'to_account_id' => ['required', 'integer', 'different:from_account_id', 'exists:cash_accounts,id_cash_account'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'occurred_at' => ['nullable', 'date'],
            'description' => ['nullable', 'string'],
            'reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $transfer = $this->transfers->transfer($data, $this->actor($request));

        return $this->success($transfer, 'Transfer antar akun kas dicatat.', 201);
    }
}
