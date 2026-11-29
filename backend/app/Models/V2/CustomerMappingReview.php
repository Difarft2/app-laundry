<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerMappingReview extends Model
{
    protected $table = 'customer_mapping_reviews';

    protected $primaryKey = 'id_mapping_review';

    protected $fillable = [
        'id_pesanan',
        'no_hp',
        'nama_sumber',
        'candidate_customer_id',
        'status',
        'alasan',
        'created_by',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'candidate_customer_id', 'id_customer');
    }
}
