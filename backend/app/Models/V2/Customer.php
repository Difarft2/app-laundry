<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'customers';

    protected $primaryKey = 'id_customer';

    protected $fillable = [
        'kode_customer',
        'nama_customer',
        'no_hp',
        'alamat',
        'provinsi_code',
        'kota_kabupaten_code',
        'kecamatan_code',
        'status_validasi',
        'sumber',
        'void_at',
        'void_by',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'void_at' => 'datetime',
        ];
    }

    public function mappingReviews(): HasMany
    {
        return $this->hasMany(CustomerMappingReview::class, 'candidate_customer_id', 'id_customer');
    }
}
