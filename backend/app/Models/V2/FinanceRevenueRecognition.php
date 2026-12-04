<?php

namespace App\Models\V2;

use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceRevenueRecognition extends Model
{
    protected $table = 'finance_revenue_recognitions';

    protected $primaryKey = 'id_revenue_recognition';

    protected $fillable = [
        'id_pesanan', 'recognized_at', 'period_date', 'gross_amount', 'discount_amount',
        'net_amount', 'status', 'source_type', 'source_id', 'idempotency_key',
        'reversal_of_id', 'adjustment_id', 'metadata', 'actor_id', 'actor_name',
    ];

    protected function casts(): array
    {
        return [
            'recognized_at' => 'datetime',
            'period_date' => 'date',
            'gross_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
