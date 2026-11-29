<?php

namespace App\Models;

use App\Models\V2\ExpenseCategory;
use App\Models\V2\ExpenseStatusHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pengeluaran extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'pengeluaran';

    protected $primaryKey = 'id_pengeluaran';

    protected $fillable = [
        'kode_pengeluaran',
        'kategori',
        'deskripsi',
        'jumlah',
        'tanggal',
        'id_user',
        'kategori_id',
        'source_type',
        'source_id',
        'source_component',
        'is_automatic',
        'status_pengeluaran',
        'biaya_benar_dikeluarkan',
        'tidak_dapat_dikembalikan',
        'bukti_biaya',
        'duplicate_key',
        'status_changed_at',
        'status_changed_by',
        'status_reason',
        'void_at',
        'void_by',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:2',
            'tanggal' => 'date',
            'is_automatic' => 'bool',
            'biaya_benar_dikeluarkan' => 'bool',
            'tidak_dapat_dikembalikan' => 'bool',
            'status_changed_at' => 'datetime',
            'void_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function kategoriBi(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'kategori_id', 'id_kategori');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ExpenseStatusHistory::class, 'id_pengeluaran', 'id_pengeluaran');
    }
}
