<?php

namespace App\Http\Requests\Api\V2\Payment\Refund;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RemainingRefundRequest extends FormRequest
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
            'kode_pesanan' => ['required', 'string', 'max:50'],
            'id_pembayaran' => ['nullable', 'integer'],
            'jenis_refund' => ['sometimes', Rule::in(['pembayaran', 'expired_funds'])],
        ];
    }
}
