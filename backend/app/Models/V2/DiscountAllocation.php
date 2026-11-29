<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;

class DiscountAllocation extends Model
{
    protected $table = 'discount_allocations';

    protected $primaryKey = 'id_alokasi_diskon';

    protected $fillable = [
        'id_pesanan',
        'id_detail_pesanan',
        'nominal',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'decimal:2',
        ];
    }
}
