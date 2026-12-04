<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Models\Pengeluaran;
use App\Models\V2\ExpensePayment;
use App\Services\V2\Finance\ExpensePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpensePaymentController extends V2Controller
{
    public function __construct(private readonly ExpensePaymentService $payments)
    {
    }

    public function index(Request $request, Pengeluaran $expense): JsonResponse
    {
        $payments = ExpensePayment::query()
            ->with(['cashAccount', 'ledgerEntry'])
            ->where('id_pengeluaran', $expense->id_pengeluaran)
            ->orderByDesc('paid_at')
            ->orderByDesc('id_expense_payment')
            ->get();

        return $this->success([
            'expense' => [
                'id_pengeluaran' => $expense->id_pengeluaran,
                'kode_pengeluaran' => $expense->kode_pengeluaran,
                'jumlah' => (float) $expense->jumlah,
                'paid_amount' => (float) ($expense->paid_amount ?? 0),
                'remaining_amount' => $expense->remaining_payment_amount,
                'payment_status' => $expense->payment_status ?? 'unverified_historical',
            ],
            'payments' => $payments,
        ]);
    }

    public function store(Request $request, Pengeluaran $expense): JsonResponse
    {
        $data = $request->validate([
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id_cash_account'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'paid_at' => ['required', 'date'],
            'payment_method' => ['nullable', 'string', 'max:60'],
            'reference' => ['nullable', 'string', 'max:120'],
            'evidence' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $payment = $this->payments->record($expense, $data, $this->actor($request));

        return $this->success($payment, 'Pembayaran pengeluaran dicatat.', 201);
    }
}
