<?php

namespace App\Http\Resources\Api\V2\Payment;

use App\Http\Resources\Api\V2\Concerns\FormatsUtcTimestamp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    use FormatsUtcTimestamp;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_refund' => $this->id_refund,
            'kode_refund' => $this->kode_refund,
            'id_pesanan' => $this->id_pesanan,
            'kode_pesanan' => $this->whenLoaded(
                'pesanan',
                fn () => $this->pesanan?->kode_pesanan
            ),
            'id_pembayaran' => $this->id_pembayaran,
            'id_percobaan' => $this->whenLoaded(
                'pembayaran',
                fn () => $this->pembayaran?->id_percobaan
            ),

            'jenis_refund' => $this->jenis_refund,
            'nominal' => (float) $this->nominal,
            'metode' => $this->metode,
            'status' => $this->status,
            'alasan' => $this->alasan,
            'evidence_type' => $this->evidence_type,
            'evidence_reference' => $this->evidence_reference,
            'evidence_detail' => $this->evidence_detail,
            'verified_amount' => $this->verified_amount === null ? null : (float) $this->verified_amount,
            'verified_at' => $this->utcTimestamp($this->verified_at),
            'verified_by' => $this->verified_by,
            'reference_number' => $this->reference_number,

            'requested_by' => $this->requested_by,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->utcTimestamp($this->approved_at),
            'rejected_by' => $this->rejected_by,
            'rejected_at' => $this->utcTimestamp($this->rejected_at),
            'paid_by' => $this->paid_by,
            'paid_at' => $this->utcTimestamp($this->paid_at),
            'void_at' => $this->utcTimestamp($this->void_at),
            'void_by' => $this->void_by,
            'void_reason' => $this->void_reason,

            'events' => $this->whenLoaded(
                'events',
                fn () => collect(RefundEventResource::collection($this->events)->resolve(request()))
                    ->map(function (array $event): array {
                        $event['occurred_at'] = $this->utcTimestamp($event['occurred_at'] ?? null);
                        $event['created_at'] = $this->utcTimestamp($event['created_at'] ?? null);

                        return $event;
                    })->all()
            ),

            'created_at' => $this->utcTimestamp($this->created_at),
            'updated_at' => $this->utcTimestamp($this->updated_at),
        ];
    }
}
