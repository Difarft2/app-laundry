<?php

namespace App\Http\Requests\Api\V2\Payment\Refund;

use Illuminate\Foundation\Http\FormRequest;

class PayRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reference_number' => ['required', 'string', 'max:100'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id_cash_account'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ];
    }
}
