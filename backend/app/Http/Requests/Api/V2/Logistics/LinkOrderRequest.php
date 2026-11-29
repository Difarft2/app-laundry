<?php

namespace App\Http\Requests\Api\V2\Logistics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_pesanan' => [
                'required',
                'integer',
                Rule::exists('pesanan', 'id_pesanan')->whereNull('void_at'),
            ],
        ];
    }
}
