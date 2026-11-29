<?php

namespace App\Http\Resources\Api\V2\Report;

use App\Http\Resources\Api\V2\Concerns\FormatsUtcTimestamp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReportDataResource extends JsonResource
{
    use FormatsUtcTimestamp;

    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->resource;

        return [
            'metadata' => $this->formatMetadata((array) ($data['metadata'] ?? [])),
            'filters' => $data['filters'] ?? [],
            'summary' => $data['summary'] ?? [],
            'details' => $data['details'] ?? [],
            'drilldown' => $data['drilldown'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function formatMetadata(array $metadata): array
    {
        $businessTimezone = $metadata['timezone'] ?? null;
        $period = $metadata['period'] ?? null;

        if (is_array($period)) {
            foreach (['start', 'end', 'previous_start', 'previous_end'] as $key) {
                if (array_key_exists($key, $period)) {
                    $period[$key] = $this->utcTimestamp($period[$key]);
                }
            }
            $metadata['period'] = $period;
        }

        $printedAt = $this->utcTimestamp($metadata['printed_at'] ?? null);
        $metadata['printed_at'] = $printedAt;
        $metadata['printed_at_iso'] = $this->utcTimestamp($metadata['printed_at_iso'] ?? $metadata['printed_at'] ?? null) ?? $printedAt;
        $metadata['business_timezone'] = $businessTimezone;
        $metadata['timezone'] = 'UTC';

        return $metadata;
    }
}
