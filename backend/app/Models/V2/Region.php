<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Region extends Model
{
    use HasFactory;

    protected $table = 'regions';

    protected $primaryKey = 'id_region';

    protected $fillable = [
        'code',
        'nama',
        'level',
        'parent_id',
        'source',
        'version',
        'aktif',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'bool',
            'imported_at' => 'datetime',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id', 'id_region');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id', 'id_region');
    }
}
