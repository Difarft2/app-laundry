<?php

namespace App\Http\Resources\Api\V2\Payment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RefundEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_refund_event' => $this->id_refund_event,
            'id_refund' => $this->id_refund,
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
