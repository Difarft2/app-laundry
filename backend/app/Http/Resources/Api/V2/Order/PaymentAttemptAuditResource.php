<?php

namespace App\Http\Resources\Api\V2\Order;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentAttemptAuditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_pembayaran' => $this->id_pembayaran,
            'id_pesanan' => $this->id_pesanan,
            'kode_pesanan' => $this->whenLoaded('pesanan', fn () => $this->pesanan?->kode_pesanan),
            'id_percobaan' => $this->id_percobaan,
            'parent_attempt_id' => $this->parent_attempt_id,
            'attempt_no' => $this->attempt_no,
            'is_latest_attempt' => (bool) $this->is_latest_attempt,
            'sumber' => $this->sumber,
            'kode_metode' => $this->kode_metode,
            'metode' => $this->whenLoaded('metodePembayaran', fn () => $this->metodePembayaran?->nama_metode),
            'idempotency_key' => $this->idempotency_key,
            'payload_hash' => $this->payload_hash,

            'status_pembayaran' => $this->status_pembayaran,
            'jumlah_bayar' => (float) $this->jumlah_bayar,
            'amount_received' => (float) $this->amount_received,
            'amount_applied' => (float) $this->amount_applied,
            'change_amount' => (float) $this->change_amount,
            'jenis_pembayaran' => $this->jenis_pembayaran,
            'tanggal_pembayaran' => $this->tanggal_pembayaran?->toDateTimeString(),
            'catatan' => $this->catatan,

            'expires_at' => $this->expires_at?->toDateTimeString(),
            'expired_at' => $this->expired_at?->toDateTimeString(),
            'expired_by' => $this->expired_by,
            'verified_at' => $this->verified_at?->toDateTimeString(),
            'verified_by' => $this->verified_by,
            'verified_by_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'rejected_at' => $this->rejected_at?->toDateTimeString(),
            'rejected_by' => $this->rejected_by,
            'rejection_reason' => $this->rejection_reason,
            'reopened_at' => $this->reopened_at?->toDateTimeString(),
            'reopened_by' => $this->reopened_by,
            'reopen_reason' => $this->reopen_reason,
            'reopen_count' => $this->reopen_count,

            'void' => [
                'void_at' => $this->void_at?->toDateTimeString(),
                'void_by' => $this->void_by,
                'void_reason' => $this->void_reason,
                'deleted_at' => $this->deleted_at?->toDateTimeString(),
            ],

            'source_reference' => [
                'entity_type' => 'pembayaran',
                'entity_id' => $this->id_pembayaran,
                'id_percobaan' => $this->id_percobaan,
                'id_pesanan' => $this->id_pesanan,
            ],

            'events' => $this->whenLoaded('attemptEvents', fn () => $this->attemptEvents
                ->sortBy('occurred_at')
                ->map(fn ($event) => [
                    'id_attempt_event' => $event->id_attempt_event,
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
