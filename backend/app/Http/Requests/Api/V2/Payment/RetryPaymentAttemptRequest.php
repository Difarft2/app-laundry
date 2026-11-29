<?php

namespace App\Http\Requests\Api\V2\Payment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RetryPaymentAttemptRequest extends FormRequest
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
            'id_metode_pembayaran' => [
                'required',
                'integer',
                Rule::exists('metode_pembayaran', 'id_metode_pembayaran')
                    ->where('is_active', true),
            ],
            'jumlah_bayar' => ['required', 'numeric', 'gt:0'],
            'amount_received' => ['required', 'numeric', 'gte:0'],
            'jenis_pembayaran' => [
                'required',
                Rule::in(['dp', 'angsuran', 'pelunasan']),
            ],
            'idempotency_key' => ['required', 'string', 'uuid'],
            'catatan' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_metode_pembayaran.exists' => 'Metode pembayaran tidak aktif atau tidak ditemukan.',
            'idempotency_key.uuid' => 'Idempotency key harus berupa UUID.',
        ];
    }
}
