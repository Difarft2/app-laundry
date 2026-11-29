<?php

namespace App\Http\Requests\Api\V2\Expense;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CorrectExpenseRequest extends FormRequest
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
            'status' => ['required', Rule::in(['berlaku', 'dibatalkan'])],
            'biaya_benar_dikeluarkan' => ['required', 'boolean'],
            'tidak_dapat_dikembalikan' => ['required', 'boolean'],
            'bukti_biaya' => ['required', 'string', 'max:255'],

            'reason' => ['required_without:alasan', 'nullable', 'string', 'max:500'],
            'alasan' => ['required_without:reason', 'nullable', 'string', 'max:500'],
        ];
    }
}
