<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\V2\CashReceipt;
use App\Services\V2\Finance\CashReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashReceiptController extends V2Controller
{
    public function __construct(private readonly CashReceiptService $receipts)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = CashReceipt::query()->with(['account', 'category'])->orderByDesc('received_at')->orderByDesc('id_cash_receipt');
        if ($request->filled('cash_account_id')) {
            $query->where('cash_account_id', (int) $request->integer('cash_account_id'));
        }
        if ($request->filled('finance_category_id')) {
            $query->where('finance_category_id', (int) $request->integer('finance_category_id'));
        }

        return $this->success($query->paginate(min((int) $request->integer('per_page', 20), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id_cash_account'],
            'finance_category_id' => ['required', 'integer', 'exists:finance_categories,id_finance_category'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'received_at' => ['nullable', 'date'],
            'source_type' => ['nullable', 'string', 'max:60'],
            'source_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $receipt = $this->receipts->create($data, $this->actor($request));

        return $this->success($receipt, 'Penerimaan kas dicatat.', 201);
    }
}
