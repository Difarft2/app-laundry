<?php

namespace App\Http\Requests\Api\V2\Payment\Refund;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('kode_pesanan')) {
            $this->merge([
                'kode_pesanan' => Str::upper(trim((string) $this->input('kode_pesanan'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $expiredFunds = $this->input('jenis_refund') === 'expired_funds';

        return [
            'kode_pesanan' => ['required', 'string', 'max:50', Rule::exists('pesanan', 'kode_pesanan')->whereNull('deleted_at')],
            'id_pembayaran' => [
                'nullable',
                'integer',
                Rule::exists('pembayaran', 'id_pembayaran')->whereNull('deleted_at'),
            ],
            'jenis_refund' => [
                'sometimes',
                Rule::in(['pembayaran', 'expired_funds']),
            ],
            'nominal' => ['required', 'numeric', 'gt:0'],
            'metode' => ['required', 'string', Rule::in(['tunai'])],
            'alasan' => ['required', 'string', 'min:3'],

            'evidence_type' => [
                'nullable',
                Rule::requiredIf($expiredFunds),
                Rule::in(['mutasi_rekening', 'bukti_transfer', 'referensi_transaksi', 'lainnya']),
            ],
            'evidence_reference' => [
                'nullable',
                Rule::requiredIf($expiredFunds),
                'string',
                'max:100',
            ],
            'evidence_detail' => [
                'nullable',
                Rule::requiredIf($expiredFunds),
                'string',
                'max:500',
            ],

            // Verification is an Owner action at approval time, never part of
            // the request payload.
            'verified_amount' => ['prohibited'],
            'verified_at' => ['prohibited'],
            'verified_by' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode_pesanan.required' => 'Nomor nota wajib diisi.',
            'kode_pesanan.exists' => 'Nomor nota tidak ditemukan.',
            'evidence_type.required' => 'Jenis bukti wajib diisi untuk refund dana kedaluwarsa.',
            'evidence_reference.required' => 'Referensi bukti wajib diisi untuk refund dana kedaluwarsa.',
            'evidence_detail.required' => 'Keterangan bukti wajib diisi untuk refund dana kedaluwarsa.',
            'metode' => 'Metode refund harus tunai.',
        ];
    }
}
