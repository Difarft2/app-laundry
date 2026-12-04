<?php

namespace App\Models\V2;

use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceRefundRecord extends Model
{
    protected $table = 'finance_refund_records';

    protected $primaryKey = 'id_finance_refund_record';

    protected $fillable = [
        'id_refund', 'id_pesanan', 'status', 'amount', 'approved_at', 'paid_at',
        'cash_ledger_entry_id', 'revenue_deduction_idempotency_key',
        'cash_out_idempotency_key', 'metadata', 'actor_id', 'actor_name',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class, 'id_refund', 'id_refund');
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
