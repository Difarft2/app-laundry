<?php

namespace App\Http\Resources\Api\V2\Kpi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KpiMetricResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var array<string, mixed> $metric */
        $metric = $this->resource;

        return $metric;
    }
}
