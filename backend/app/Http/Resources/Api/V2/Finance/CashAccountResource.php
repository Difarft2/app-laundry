<?php

namespace App\Http\Resources\Api\V2\Finance;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $balance = $this->resource->balance_summary ?? null;

        return [
            'id_cash_account' => $this->id_cash_account,
            'kode_akun' => $this->kode_akun,
            'nama_akun' => $this->nama_akun,
            'tipe_akun' => $this->tipe_akun,
            'deskripsi' => $this->deskripsi,
            'is_default' => (bool) $this->is_default,
            'is_active' => (bool) $this->is_active,
            'metadata' => $this->metadata,
            'balance' => $balance,
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }
}
