<?php

namespace App\Http\Resources\Api\V2\Payment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentReconciliationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_rekonsiliasi' => $this->id_rekonsiliasi,
            'id_pesanan' => $this->id_pesanan,
            'total_harga' => (float) $this->total_harga,
            'total_applied' => (float) $this->total_applied,
            'piutang' => (float) $this->piutang,
            'status' => $this->status,
            'calculated_at' => $this->calculated_at?->toDateTimeString(),
            'metadata' => $this->metadata,
        ];
    }
}
