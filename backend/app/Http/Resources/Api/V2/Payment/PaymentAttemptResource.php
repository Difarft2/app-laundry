<?php

namespace App\Http\Resources\Api\V2\Payment;

use App\Http\Resources\Api\V2\Concerns\FormatsUtcTimestamp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentAttemptResource extends JsonResource
{
    use FormatsUtcTimestamp;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_pembayaran' => $this->id_pembayaran,
            'kode_pembayaran' => $this->kode_pembayaran,
            'id_pesanan' => $this->id_pesanan,
            'kode_pesanan' => $this->whenLoaded(
                'pesanan',
                fn () => $this->pesanan?->kode_pesanan
            ),
            'total_harga' => $this->whenLoaded(
                'pesanan',
                fn () => $this->pesanan ? (float) $this->pesanan->total_harga : null
            ),

            'id_percobaan' => $this->id_percobaan,
            'parent_attempt_id' => $this->parent_attempt_id,
            'attempt_no' => (int) $this->attempt_no,
            'is_latest_attempt' => (bool) $this->is_latest_attempt,

            'id_metode_pembayaran' => $this->id_metode_pembayaran,
            'nama_metode' => $this->whenLoaded(
                'metodePembayaran',
                fn () => $this->metodePembayaran?->nama_metode
            ),
            'kode_metode' => $this->kode_metode,

            'id_user' => $this->id_user,
            'nama_user' => $this->whenLoaded('user', fn () => $this->user?->name),
            'sumber' => $this->sumber,

            'jumlah_bayar' => (float) $this->jumlah_bayar,
            'amount_received' => (float) $this->amount_received,
            'amount_applied' => (float) $this->amount_applied,
            'change_amount' => (float) $this->change_amount,

            'jenis_pembayaran' => $this->jenis_pembayaran,
            'status_pembayaran' => $this->status_pembayaran,
            'tanggal_pembayaran' => $this->utcTimestamp($this->tanggal_pembayaran),
            'catatan' => $this->catatan,

            'idempotency_key' => $this->idempotency_key,
            'payload_hash' => $this->payload_hash,

            'expires_at' => $this->utcTimestamp($this->expires_at),
            'expired_at' => $this->utcTimestamp($this->expired_at),
            'expired_by' => $this->expired_by,
            'verified_at' => $this->utcTimestamp($this->verified_at),
            'verified_by' => $this->verified_by,
            'rejected_at' => $this->utcTimestamp($this->rejected_at),
            'rejected_by' => $this->rejected_by,
            'rejection_reason' => $this->rejection_reason,
            'reopened_at' => $this->utcTimestamp($this->reopened_at),
            'reopened_by' => $this->reopened_by,
            'reopen_reason' => $this->reopen_reason,
            'reopen_count' => (int) $this->reopen_count,

            'void_at' => $this->utcTimestamp($this->void_at),
            'void_by' => $this->void_by,
            'void_reason' => $this->void_reason,

            'events' => $this->whenLoaded(
                'attemptEvents',
                fn () => collect(
                    PaymentAttemptEventResource::collection($this->attemptEvents)->resolve(request())
                )->map(function (array $event): array {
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
