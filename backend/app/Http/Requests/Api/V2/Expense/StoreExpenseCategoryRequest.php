<?php

namespace App\Http\Requests\Api\V2\Expense;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kode_kategori' => [
                'required',
                'string',
                'max:50',
                Rule::unique('expense_categories', 'kode_kategori')->whereNull('deleted_at'),
            ],
            'nama_kategori' => [
                'required',
                'string',
                'max:100',
                Rule::unique('expense_categories', 'nama_kategori')->whereNull('deleted_at'),
            ],
            'aktif' => ['sometimes', 'boolean'],
        ];
    }
}
