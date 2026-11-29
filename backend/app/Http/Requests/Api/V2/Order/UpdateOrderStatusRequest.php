<?php

namespace App\Http\Requests\Api\V2\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateOrderStatusRequest extends FormRequest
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
            'status_pesanan' => ['sometimes', 'string', Rule::in([
                'diproses',
                'finishing',
                'siap_diambil',
                'selesai',
                'dibatalkan',
            ])],
            'status' => ['sometimes', 'string', Rule::in([
                'diproses',
                'finishing',
                'siap_diambil',
                'selesai',
                'dibatalkan',
            ])],
            'sub_status' => ['sometimes', 'nullable', Rule::in(['siap_diambil'])],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
            'alasan' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->filled('status_pesanan') && ! $this->filled('status') && ! $this->filled('sub_status')) {
                    $validator->errors()->add('status_pesanan', 'Status tujuan wajib diisi.');
                }
            },
        ];
    }

    /**
     * Normalized payload for OrderService::transition().
     *
     * @return array<string, mixed>
     */
    public function orderData(): array
    {
        $validated = $this->validated();
        $status = $validated['status_pesanan'] ?? $validated['status'] ?? null;

        if (($validated['sub_status'] ?? null) === 'siap_diambil' && $status === null) {
            $status = 'finishing';
        }

        return array_filter([
            'status' => $status,
            'sub_status' => $validated['sub_status'] ?? null,
            'keterangan' => $validated['keterangan'] ?? $validated['reason'] ?? $validated['alasan'] ?? null,
        ], fn ($value) => $value !== null);
    }
}
