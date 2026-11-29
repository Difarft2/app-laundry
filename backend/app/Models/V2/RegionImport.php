<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;

class RegionImport extends Model
{
    protected $table = 'region_imports';

    protected $primaryKey = 'id_region_import';

    protected $fillable = [
        'source',
        'version',
        'imported_by',
        'row_count',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }
}
