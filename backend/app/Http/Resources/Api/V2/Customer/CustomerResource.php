<?php

namespace App\Http\Resources\Api\V2\Customer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_customer' => $this->id_customer,
            'kode_customer' => $this->kode_customer,
            'nama_customer' => $this->nama_customer,
            'no_hp' => $this->no_hp,
            'alamat' => $this->alamat,
            'provinsi_code' => $this->provinsi_code,
            'kota_kabupaten_code' => $this->kota_kabupaten_code,
            'kecamatan_code' => $this->kecamatan_code,
            'status_validasi' => $this->status_validasi,
            'sumber' => $this->sumber,
            'void_at' => $this->void_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
