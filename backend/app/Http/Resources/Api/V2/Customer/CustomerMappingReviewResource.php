<?php

namespace App\Http\Resources\Api\V2\Customer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerMappingReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id_mapping_review' => $this->id_mapping_review,
            'id_pesanan' => $this->id_pesanan,
            'no_hp' => $this->no_hp,
            'nama_sumber' => $this->nama_sumber,
            'status' => $this->status,
            'alasan' => $this->alasan,
            'candidate_customer_id' => $this->candidate_customer_id,
            'candidate' => $this->whenLoaded(
                'candidate',
                fn () => $this->candidate === null ? null : new CustomerResource($this->candidate)
            ),
            'created_by' => $this->created_by,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
