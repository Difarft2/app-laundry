<?php

namespace App\Models\V2;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Refund extends Model
{
    use HasFactory;

    protected $table = 'refunds';

    protected $primaryKey = 'id_refund';

    protected $fillable = [
        'kode_refund',
        'id_pesanan',
        'id_pembayaran',
        'jenis_refund',
        'nominal',
        'metode',
        'status',
        'alasan',
        'evidence_type',
        'evidence_reference',
        'evidence_detail',
        'verified_amount',
        'verified_at',
        'verified_by',
        'reference_number',
        'requested_by',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'paid_by',
        'paid_at',
        'void_at',
        'void_by',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'decimal:2',
            'verified_amount' => 'decimal:2',
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'paid_at' => 'datetime',
            'void_at' => 'datetime',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class, 'id_pembayaran', 'id_pembayaran');
    }

    public function events(): HasMany
    {
        return $this->hasMany(RefundEvent::class, 'id_refund', 'id_refund');
    }
}
