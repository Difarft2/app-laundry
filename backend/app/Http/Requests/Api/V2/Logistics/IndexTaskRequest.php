<?php

namespace App\Http\Requests\Api\V2\Logistics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'max:30'],
            'sumber' => ['nullable', 'string', 'in:internal,landing'],
            'jenis' => ['nullable', 'string', 'in:penjemputan,pengantaran'],
            'id_kurir' => ['nullable', 'integer'],
            'unassigned' => ['nullable', Rule::in(['1', '0', 'true', 'false'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'include_void' => ['nullable', Rule::in(['1', '0', 'true', 'false'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
