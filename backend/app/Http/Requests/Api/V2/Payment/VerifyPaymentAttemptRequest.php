<?php

namespace App\Http\Requests\Api\V2\Payment;

use Illuminate\Foundation\Http\FormRequest;

class VerifyPaymentAttemptRequest extends FormRequest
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
            'catatan' => ['nullable', 'string'],
        ];
    }
}
