<?php

namespace App\Http\Requests\Api\V2\Expense;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateExpenseStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['berlaku', 'dibatalkan'])],
            'alasan' => ['required_if:status,dibatalkan', 'nullable', 'string', 'max:500'],
            'biaya_benar_dikeluarkan' => ['sometimes', 'boolean'],
            'tidak_dapat_dikembalikan' => ['sometimes', 'boolean'],
            'bukti_biaya' => ['nullable', 'string', 'max:255'],
        ];
    }
}
