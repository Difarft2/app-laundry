<?php

namespace App\Http\Requests\Api\V2\Expense;

use Illuminate\Foundation\Http\FormRequest;

class IndexExpenseCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'include_nonactive' => ['nullable', 'boolean'],
        ];
    }
}
