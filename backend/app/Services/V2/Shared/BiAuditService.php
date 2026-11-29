<?php

namespace App\Services\V2\Shared;

use App\Models\User;
use App\Models\V2\BiAuditTrail;

final class BiAuditService
{
    public function __construct(private readonly BiClock $clock)
    {
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(
        string $entityType,
        int|string|null $entityId,
        string $action,
        ?User $actor,
        ?string $reason = null,
        array $before = [],
        array $after = [],
    ): BiAuditTrail {
        return BiAuditTrail::create([
            'entity_type' => $entityType,
            'entity_id' => is_numeric($entityId) ? (int) $entityId : null,
            'action' => $action,
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'system',
            'reason' => $reason,
            'before' => $before ?: null,
            'after' => $after ?: null,
            'occurred_at' => $this->clock->nowForDatabase(),
        ]);
    }
}
