<?php

namespace App\Http\Requests\Api\V2\Payment\Refund;

use App\Models\V2\Refund;
use App\Services\V2\Payment\RefundService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApproveRefundRequest extends FormRequest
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
        $refund = $this->route('refund');
        $isExpiredFunds = $refund instanceof Refund
            && (string) $refund->jenis_refund === RefundService::JENIS_EXPIRED_FUNDS;

        return [
            'verified_amount' => [
                'nullable',
                Rule::requiredIf($isExpiredFunds),
                'numeric',
                'gt:0',
            ],
            'evidence_confirmation' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'verified_amount.required' => 'Nominal terverifikasi wajib diisi untuk refund dana kedaluwarsa.',
            'verified_amount.numeric' => 'Nominal terverifikasi harus berupa angka.',
            'verified_amount.gt' => 'Nominal terverifikasi harus lebih dari nol.',
        ];
    }
}
