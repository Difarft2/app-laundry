<?php

namespace App\Http\Requests\Api\V2\Expense;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kategori_id' => [
                'required',
                'integer',
                Rule::exists('expense_categories', 'id_kategori')
                    ->where(fn ($query) => $query->where('aktif', true)->whereNull('deleted_at')),
            ],
            'deskripsi' => ['nullable', 'string', 'max:255'],
            'jumlah' => ['required', 'numeric', 'gt:0'],
            'tanggal' => ['required', 'date'],
            'biaya_benar_dikeluarkan' => ['sometimes', 'boolean'],
            'tidak_dapat_dikembalikan' => ['sometimes', 'boolean'],
            'bukti_biaya' => ['nullable', 'string', 'max:255'],
            'source_type' => ['nullable', 'string', 'max:80'],
            'source_id' => ['nullable', 'integer'],
            'source_component' => ['nullable', 'string', 'max:80'],

            'override_duplicate' => ['sometimes', 'boolean'],
            'override_reason' => [
                'required_if:override_duplicate,true',
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }
}
