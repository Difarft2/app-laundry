<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;

class PaymentReconciliation extends Model
{
    protected $table = 'payment_reconciliations';

    protected $primaryKey = 'id_rekonsiliasi';

    protected $fillable = [
        'id_pesanan',
        'total_harga',
        'total_applied',
        'piutang',
        'status',
        'calculated_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'total_harga' => 'decimal:2',
            'total_applied' => 'decimal:2',
            'piutang' => 'decimal:2',
            'calculated_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
