<?php

namespace App\Http\Requests\Api\V2\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteOrderRequest extends FormRequest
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
            'bukti_serah_terima' => ['required', 'string', 'max:255'],
            'nama_penerima' => ['required', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
            'fulfillment_type' => ['sometimes', 'nullable', Rule::in(['delivery', 'dropoff', 'pickup_outlet'])],
        ];
    }
}
