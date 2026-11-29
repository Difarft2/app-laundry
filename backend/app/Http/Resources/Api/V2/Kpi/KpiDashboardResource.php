<?php

namespace App\Http\Resources\Api\V2\Kpi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KpiDashboardResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->resource;

        return [
            'scope' => $data['scope'] ?? null,
            'scope_detail' => $data['scope_detail'] ?? null,
            'period' => $data['period'] ?? null,
            'groups' => $data['groups'] ?? [],
            'metrics' => $data['metrics'] ?? [],
        ];
    }
}
