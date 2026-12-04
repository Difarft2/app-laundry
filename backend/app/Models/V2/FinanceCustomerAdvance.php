<?php

namespace App\Models\V2;

use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceCustomerAdvance extends Model
{
    protected $table = 'finance_customer_advances';

    protected $primaryKey = 'id_customer_advance';

    protected $fillable = [
        'id_pesanan', 'customer_id', 'cash_receipt_id', 'id_pembayaran', 'source_type',
        'source_id', 'amount_received', 'amount_allocated', 'amount_refunded',
        'amount_remaining', 'status', 'received_at', 'allocated_at', 'idempotency_key',
        'metadata', 'actor_id', 'actor_name',
    ];

    protected function casts(): array
    {
        return [
            'amount_received' => 'decimal:2',
            'amount_allocated' => 'decimal:2',
            'amount_refunded' => 'decimal:2',
            'amount_remaining' => 'decimal:2',
            'received_at' => 'datetime',
            'allocated_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function cashReceipt(): BelongsTo
    {
        return $this->belongsTo(CashReceipt::class, 'cash_receipt_id', 'id_cash_receipt');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
