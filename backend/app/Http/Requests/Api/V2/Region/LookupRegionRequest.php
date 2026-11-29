<?php

namespace App\Http\Requests\Api\V2\Region;

use Illuminate\Contracts\Validation\Validator as Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class LookupRegionRequest extends FormRequest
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
            'provinsi_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'kota_kabupaten_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'kecamatan_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'desa_code' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator, response()->json([
            'success' => false,
            'message' => 'Validasi gagal.',
            'errors' => $validator->errors()->toArray(),
        ], 422));
    }
}
