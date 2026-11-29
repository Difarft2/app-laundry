<?php

namespace App\Http\Resources\Api\V2\Report;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReportDefinitionResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var array<string, mixed> $report */
        $report = $this->resource;

        return [
            'id' => $report['id'] ?? null,
            'report_id' => $report['id'] ?? null,
            'name' => $report['name'] ?? '',
            'description' => $report['description'] ?? '',
            'kind' => $report['kind'] ?? '',
            'filters' => $report['filters'] ?? [],
            'kpis' => $report['kpis'] ?? [],
            'drilldown' => $report['drilldown'] ?? [],
            'definitions' => $report['definitions'] ?? [],
            'access' => $report['access'] ?? [],
        ];
    }
}
