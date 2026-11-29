<?php

namespace App\Http\Resources\Api\V2\Order;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RefundAuditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_refund' => $this->id_refund,
            'kode_refund' => $this->kode_refund,
            'id_pesanan' => $this->id_pesanan,
            'kode_pesanan' => $this->whenLoaded('pesanan', fn () => $this->pesanan?->kode_pesanan),
            'id_pembayaran' => $this->id_pembayaran,
            'id_percobaan' => $this->whenLoaded('pembayaran', fn () => $this->pembayaran?->id_percobaan),
            'jenis_refund' => $this->jenis_refund,
            'nominal' => (float) $this->nominal,
            'metode' => $this->metode,
            'status' => $this->status,
            'alasan' => $this->alasan,
            'reference_number' => $this->reference_number,

            'requested_by' => $this->requested_by,
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at?->toDateTimeString(),
            'rejected_by' => $this->rejected_by,
            'rejected_at' => $this->rejected_at?->toDateTimeString(),
            'paid_by' => $this->paid_by,
            'paid_at' => $this->paid_at?->toDateTimeString(),

            'void' => [
                'void_at' => $this->void_at?->toDateTimeString(),
                'void_by' => $this->void_by,
                'void_reason' => $this->void_reason,
            ],

            'source_reference' => [
                'entity_type' => 'refund',
                'entity_id' => $this->id_refund,
                'id_pesanan' => $this->id_pesanan,
                'id_pembayaran' => $this->id_pembayaran,
            ],

            'events' => $this->whenLoaded('events', fn () => $this->events
                ->sortBy('occurred_at')
                ->map(fn ($event) => [
                    'id_refund_event' => $event->id_refund_event,
                    'action' => $event->action,
                    'status_sebelumnya' => $event->status_sebelumnya,
                    'status_selanjutnya' => $event->status_selanjutnya,
                    'actor_id' => $event->actor_id,
                    'actor_name' => $event->actor_name,
                    'reason' => $event->reason,
                    'metadata' => $event->metadata,
                    'occurred_at' => $event->occurred_at?->toDateTimeString(),
                ])
                ->values()
                ->all()),
        ];
    }
}
