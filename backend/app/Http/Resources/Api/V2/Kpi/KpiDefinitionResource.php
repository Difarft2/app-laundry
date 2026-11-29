<?php

namespace App\Http\Resources\Api\V2\Kpi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KpiDefinitionResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var array<string, mixed> $definition */
        $definition = $this->resource;

        return [
            'code' => $definition['code'],
            'label' => $definition['label'],
            'group' => $definition['group'],
            'unit' => $definition['unit'],
            'formula' => $definition['formula'],
            'source' => $definition['source'],
            'grain' => $definition['grain'],
            'filters' => $definition['filters'],
            'timezone' => $definition['timezone'],
            'readiness' => $definition['readiness'],
            'basis' => $definition['basis'],
        ];
    }
}
