<?php

namespace App\Http\Requests\Api\V2\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListOrdersRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:100'],
            'status_pesanan' => ['nullable', Rule::in(['menunggu', 'diproses', 'finishing', 'selesai', 'dibatalkan'])],
            'sub_status' => ['nullable', Rule::in(['siap_diambil'])],
            'fulfillment_type' => ['nullable', Rule::in(['delivery', 'dropoff', 'pickup_outlet'])],
            'customer_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
