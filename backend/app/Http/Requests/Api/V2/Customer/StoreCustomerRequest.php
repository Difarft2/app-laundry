<?php

namespace App\Http\Requests\Api\V2\Customer;

use Illuminate\Contracts\Validation\Validator as Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class StoreCustomerRequest extends FormRequest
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
            'nama_customer' => ['required_without:nama_pelanggan', 'string', 'max:150'],
            'nama_pelanggan' => ['required_without:nama_customer', 'string', 'max:150'],
            'no_hp' => ['required', 'string', 'max:20'],
            'alamat' => ['sometimes', 'nullable', 'string'],
            'provinsi_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'kota_kabupaten_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'kecamatan_code' => ['sometimes', 'nullable', 'string', 'max:50'],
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
