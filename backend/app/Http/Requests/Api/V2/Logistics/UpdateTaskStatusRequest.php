<?php

namespace App\Http\Requests\Api\V2\Logistics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status_antar_jemput' => [
                'required',
                Rule::in([
                    'menunggu_verifikasi',
                    'menunggu',
                    'ditugaskan',
                    'menuju_lokasi',
                    'barang_diambil',
                    'barang_diantar',
                    'menuju_laundry',
                    'pakaian_sampai_laundry',
                    'selesai',
                    'gagal',
                ]),
            ],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'nama_penerima' => ['nullable', 'string', 'max:150'],
            'biaya_aktual' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
