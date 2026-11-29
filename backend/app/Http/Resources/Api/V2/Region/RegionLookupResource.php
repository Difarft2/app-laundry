<?php

namespace App\Http\Resources\Api\V2\Region;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegionLookupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'hierarchy' => $this['hierarchy'] ?? [],
            'provinsi_options' => $this['provinsi_options'] ?? [],
            'unmapped_codes' => $this['unmapped_codes'] ?? [],
            'unmapped' => $this['unmapped'] ?? [],
            'all_mapped' => (bool) ($this['all_mapped'] ?? false),
            'master' => $this['master'] ?? null,
        ];
    }
}
