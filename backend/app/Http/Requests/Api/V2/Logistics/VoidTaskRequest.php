<?php

namespace App\Http\Requests\Api\V2\Logistics;

use Illuminate\Foundation\Http\FormRequest;

class VoidTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'alasan' => ['required', 'string', 'max:500'],
        ];
    }
}
