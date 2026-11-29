<?php

namespace App\Http\Resources\Api\V2\Region;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_region' => $this->id_region,
            'code' => $this->code,
            'nama' => $this->nama,
            'level' => $this->level,
            'parent_id' => $this->parent_id,
            'parent_code' => $this->whenLoaded('parent', fn () => $this->parent?->code),
            'source' => $this->source,
            'version' => $this->version,
            'aktif' => (bool) $this->aktif,
            'imported_at' => $this->imported_at,
            'children' => $this->whenLoaded('children', fn () => RegionResource::collection($this->children)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
