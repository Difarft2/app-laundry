<?php

namespace App\Http\Resources\Api\V2\Payment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentAttemptEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_attempt_event' => $this->id_attempt_event,
            'id_pembayaran' => $this->id_pembayaran,
            'id_pesanan' => $this->id_pesanan,
            'action' => $this->action,
            'status_sebelumnya' => $this->status_sebelumnya,
            'status_selanjutnya' => $this->status_selanjutnya,
            'actor_id' => $this->actor_id,
            'actor_name' => $this->actor_name,
            'reason' => $this->reason,
            'metadata' => $this->metadata,
            'occurred_at' => $this->occurred_at?->toDateTimeString(),
            'created_at' => $this->created_at?->toDateTimeString(),
        ];
    }
}
