<?php

namespace App\Http\Requests\Api\V2\Payment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPaymentRequest extends FormRequest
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
            'status_pembayaran' => [
                'sometimes',
                Rule::in(['berhasil', 'menunggu', 'dibatalkan', 'kedaluwarsa']),
            ],
            'kode_metode' => [
                'sometimes',
                Rule::in(['tunai', 'transfer_bank', 'qris']),
            ],
            'jenis_pembayaran' => [
                'sometimes',
                Rule::in(['dp', 'angsuran', 'pelunasan']),
            ],
            'id_pesanan' => ['sometimes', 'integer'],
            'is_latest_attempt' => ['sometimes', 'boolean'],
            'tanggal_mulai' => ['sometimes', 'date'],
            'tanggal_selesai' => ['sometimes', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
