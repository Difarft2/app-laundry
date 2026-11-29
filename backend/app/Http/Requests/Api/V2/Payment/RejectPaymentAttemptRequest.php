<?php

namespace App\Http\Requests\Api\V2\Payment;

use Illuminate\Foundation\Http\FormRequest;

class RejectPaymentAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('reason') && $this->filled('alasan')) {
            $this->merge(['reason' => $this->input('alasan')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3'],
        ];
    }
}
