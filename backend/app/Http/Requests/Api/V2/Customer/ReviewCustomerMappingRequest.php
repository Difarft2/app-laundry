<?php

namespace App\Http\Requests\Api\V2\Customer;

use Illuminate\Contracts\Validation\Validator as Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReviewCustomerMappingRequest extends FormRequest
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
            'status' => ['required', Rule::in(['disetujui', 'ditolak'])],
            'alasan' => ['required', 'string', 'min:3'],
            'candidate_customer_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:customers,id_customer',
            ],
            'nama_sumber' => ['sometimes', 'required', 'string', 'max:150'],
            'no_hp' => ['sometimes', 'required', 'string', 'max:20'],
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
