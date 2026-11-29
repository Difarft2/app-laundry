<?php

namespace App\Http\Resources\Api\V2\Order;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditTrailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_audit' => $this->id_audit,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            'source_reference' => [
                'entity_type' => $this->entity_type,
                'entity_id' => $this->entity_id,
            ],
            'action' => $this->action,
            'actor' => [
                'id' => $this->actor_id,
                'name' => $this->actor_name,
            ],
            'reason' => $this->reason,
            'before' => $this->before,
            'after' => $this->after,
            'occurred_at' => $this->occurred_at?->toDateTimeString(),
            'created_at' => $this->created_at?->toDateTimeString(),
        ];
    }
}
