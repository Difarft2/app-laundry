<?php

namespace App\Http\Requests\Api\V2\Expense;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'kategori_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:berlaku,dibatalkan'],
            'is_automatic' => ['nullable', Rule::in(['1', '0', 'true', 'false'])],
            'source_type' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'include_void' => ['nullable', Rule::in(['1', '0', 'true', 'false'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
