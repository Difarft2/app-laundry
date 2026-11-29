<?php

namespace App\Http\Resources\Api\V2\Logistics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_antar_jemput' => $this->id_antar_jemput,
            'sumber' => $this->sumber,
            'landing_reference' => $this->landing_reference,
            'id_pesanan' => $this->id_pesanan,
            'jenis_antar_jemput' => $this->jenis_antar_jemput,
            'status_antar_jemput' => $this->status_antar_jemput,
            'alamat_tujuan' => $this->alamat_tujuan,
            'nama_penerima' => $this->nama_penerima,
            'no_hp_penerima' => $this->no_hp_penerima,
            'provinsi_code' => $this->provinsi_code,
            'kota_kabupaten_code' => $this->kota_kabupaten_code,
            'kecamatan_code' => $this->kecamatan_code,
            'jadwal' => $this->jadwal?->toDateTimeString(),
            'tanggal_selesai' => $this->tanggal_selesai?->toDateTimeString(),
            'catatan' => $this->catatan,
            'biaya_aktual' => $this->biaya_aktual === null ? null : (float) $this->biaya_aktual,
            'verified_at' => $this->verified_at?->toDateTimeString(),
            'verified_by' => $this->verified_by,
            'void_at' => $this->void_at?->toDateTimeString(),
            'void_by' => $this->void_by,
            'void_reason' => $this->void_reason,
            'id_kurir' => $this->id_kurir,
            'kurir' => $this->whenLoaded('kurir', fn () => $this->kurir === null ? null : [
                'id' => $this->kurir->id,
                'name' => $this->kurir->name,
                'no_hp' => $this->kurir->no_hp,
                'deleted_at' => $this->kurir->deleted_at?->toDateTimeString(),
            ]),
            'pesanan' => $this->whenLoaded('pesanan', fn () => $this->pesanan === null ? null : [
                'id_pesanan' => $this->pesanan->id_pesanan,
                'kode_pesanan' => $this->pesanan->kode_pesanan,
                'status_pesanan' => $this->pesanan->status_pesanan,
                'total_harga' => (float) $this->pesanan->total_harga,
            ]),
            'riwayat' => $this->whenLoaded('riwayatAntarJemput', fn () => $this->riwayatAntarJemput->map(fn ($riwayat) => [
                'id_riwayat_antar_jemput' => $riwayat->id_riwayat_antar_jemput,
                'status_sebelumnya' => $riwayat->status_sebelumnya,
                'status_selanjutnya' => $riwayat->status_selanjutnya,
                'keterangan' => $riwayat->keterangan,
                'tanggal_perubahan' => $riwayat->tanggal_perubahan?->toDateTimeString(),
                'actor' => $riwayat->user?->name,
            ])->all()),
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }
}
