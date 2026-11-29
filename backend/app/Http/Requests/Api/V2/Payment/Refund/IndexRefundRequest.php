<?php

namespace App\Http\Requests\Api\V2\Payment\Refund;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRefundRequest extends FormRequest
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
            'status' => [
                'sometimes',
                Rule::in(['diajukan', 'disetujui', 'ditolak', 'dibayarkan', 'void']),
            ],
            'jenis_refund' => [
                'sometimes',
                Rule::in(['pembayaran', 'expired_funds']),
            ],
            'id_pesanan' => ['sometimes', 'integer'],
            'metode' => ['sometimes', 'string'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
