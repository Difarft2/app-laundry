<?php

namespace App\Http\Requests\Api\V2\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared period/filter validation for all V2 audit endpoints.
 */
class AuditQueryRequest extends FormRequest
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
            'period' => ['sometimes', Rule::in(['daily', 'weekly', 'monthly', 'yearly', 'custom'])],
            'from' => ['required_if:period,custom', 'nullable', 'date'],
            'to' => ['required_if:period,custom', 'nullable', 'date'],

            'entity_type' => ['sometimes', 'nullable', 'string', 'max:80'],
            'entity_id' => ['sometimes', 'nullable', 'integer'],
            'action' => ['sometimes', 'nullable', 'string', 'max:80'],
            'actor_id' => ['sometimes', 'nullable', 'integer'],

            'id_pesanan' => ['sometimes', 'nullable', 'integer'],
            'status_pembayaran' => ['sometimes', 'nullable', Rule::in(['berhasil', 'menunggu', 'dibatalkan', 'kedaluwarsa'])],
            'status_pengeluaran' => ['sometimes', 'nullable', Rule::in(['berlaku', 'dibatalkan'])],
            'status_refund' => ['sometimes', 'nullable', Rule::in(['diajukan', 'disetujui', 'ditolak', 'dibayarkan', 'void'])],
            'jenis_refund' => ['sometimes', 'nullable', Rule::in(['pembayaran', 'expired_funds'])],

            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
