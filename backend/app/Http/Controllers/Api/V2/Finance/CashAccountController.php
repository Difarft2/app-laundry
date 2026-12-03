<?php

namespace App\Http\Controllers\Api\V2\Finance;

use App\Http\Controllers\Api\V2\V2Controller;
use App\Http\Resources\Api\V2\Finance\CashAccountResource;
use App\Models\V2\CashAccount;
use App\Services\V2\Finance\CashAccountService;
use App\Services\V2\Finance\CashLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashAccountController extends V2Controller
{
    public function __construct(
        private readonly CashAccountService $accounts,
        private readonly CashLedgerService $ledger,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $accounts = $this->accounts->list();
        $accounts->each(function (CashAccount $account): void {
            $account->balance_summary = $this->ledger->balanceForAccount($account);
        });

        return $this->success(CashAccountResource::collection($accounts));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama_akun' => ['required', 'string', 'max:120'],
            'tipe_akun' => ['required', 'in:tunai,bank,e_wallet,other'],
            'deskripsi' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'metadata' => ['nullable', 'array'],
        ]);

        $account = $this->accounts->create($data, $this->actor($request));
        $account->balance_summary = $this->ledger->balanceForAccount($account);

        return $this->success(new CashAccountResource($account), 'Akun kas dibuat.', 201);
    }

    public function update(Request $request, CashAccount $cashAccount): JsonResponse
    {
        $data = $request->validate([
            'nama_akun' => ['sometimes', 'string', 'max:120'],
            'tipe_akun' => ['sometimes', 'in:tunai,bank,e_wallet,other'],
            'deskripsi' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'metadata' => ['nullable', 'array'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $account = $this->accounts->update($cashAccount, $data, $this->actor($request));
        $account->balance_summary = $this->ledger->balanceForAccount($account);

        return $this->success(new CashAccountResource($account), 'Akun kas diperbarui.');
    }
}
