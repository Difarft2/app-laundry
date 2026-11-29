<?php

namespace App\Http\Requests\Api\V2\Logistics;

use Illuminate\Foundation\Http\FormRequest;

class VerifyLandingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'keterangan' => ['nullable', 'string', 'max:500'],
        ];
    }
}
