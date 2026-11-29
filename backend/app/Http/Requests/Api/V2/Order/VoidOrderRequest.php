<?php

namespace App\Http\Requests\Api\V2\Order;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class VoidOrderRequest extends FormRequest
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
            'reason' => ['sometimes', 'required_without:alasan', 'string', 'max:500'],
            'alasan' => ['sometimes', 'required_without:reason', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->filled('reason') && ! $this->filled('alasan')) {
                    $validator->errors()->add('reason', 'Alasan void wajib diisi.');
                }
            },
        ];
    }

    public function voidReason(): string
    {
        $reason = $this->input('reason') ?? $this->input('alasan');

        return trim((string) $reason);
    }
}
