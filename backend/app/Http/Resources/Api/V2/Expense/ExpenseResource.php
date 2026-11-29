<?php

namespace App\Http\Resources\Api\V2\Expense;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id_pengeluaran' => $this->id_pengeluaran,
            'kode_pengeluaran' => $this->kode_pengeluaran,
            'kategori_id' => $this->kategori_id,
            'kategori' => $this->whenLoaded('kategoriBi', fn () => $this->kategoriBi?->nama_kategori, $this->kategori),
            'deskripsi' => $this->deskripsi,
            'jumlah' => (float) $this->jumlah,
            'tanggal' => $this->tanggal?->toDateString(),
            'id_user' => $this->id_user,
            'dicatat_oleh' => $this->whenLoaded('user', fn () => $this->user?->name),
            'status_pengeluaran' => $this->status_pengeluaran,
            'is_automatic' => (bool) $this->is_automatic,
            'biaya_benar_dikeluarkan' => (bool) $this->biaya_benar_dikeluarkan,
            'tidak_dapat_dikembalikan' => (bool) $this->tidak_dapat_dikembalikan,
            'bukti_biaya' => $this->bukti_biaya,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'source_component' => $this->source_component,
            'duplicate_key' => $this->duplicate_key,
            'status_changed_at' => $this->status_changed_at?->toDateTimeString(),
            'status_changed_by' => $this->status_changed_by,
            'status_reason' => $this->status_reason,
            'void_at' => $this->void_at?->toDateTimeString(),
            'void_by' => $this->void_by,
            'void_reason' => $this->void_reason,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }
}
