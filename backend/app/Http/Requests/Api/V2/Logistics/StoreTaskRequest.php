<?php

namespace App\Http\Requests\Api\V2\Logistics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sumber' => ['required', Rule::in(['internal', 'landing'])],
            'id_pesanan' => [
                'required_if:sumber,internal',
                'nullable',
                'integer',
                Rule::exists('pesanan', 'id_pesanan')->whereNull('void_at'),
            ],
            'landing_reference' => ['required_if:sumber,landing', 'nullable', 'string', 'max:100'],
            'jenis_antar_jemput' => ['required', Rule::in(['penjemputan', 'pengantaran'])],
            'id_kurir' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'alamat_tujuan' => ['required', 'string'],
            'nama_penerima' => ['nullable', 'string', 'max:150'],
            'no_hp_penerima' => ['nullable', 'string', 'max:20'],
            'jadwal' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string'],
            'biaya_aktual' => ['nullable', 'numeric', 'min:0'],
            'provinsi_code' => ['nullable', 'string', 'max:50'],
            'kota_kabupaten_code' => ['nullable', 'string', 'max:50'],
            'kecamatan_code' => ['nullable', 'string', 'max:50'],
        ];
    }
}
