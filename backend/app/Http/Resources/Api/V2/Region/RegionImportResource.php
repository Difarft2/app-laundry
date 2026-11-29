<?php

namespace App\Http\Resources\Api\V2\Region;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegionImportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_region_import' => $this->id_region_import,
            'source' => $this->source,
            'version' => $this->version,
            'imported_by' => $this->imported_by,
            'row_count' => $this->row_count,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
