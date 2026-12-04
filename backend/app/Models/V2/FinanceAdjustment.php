<?php

namespace App\Models\V2;

use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceAdjustment extends Model
{
    protected $table = 'finance_adjustments';

    protected $primaryKey = 'id_adjustment';

    protected $fillable = [
        'kode_adjustment', 'id_pesanan', 'source_type', 'source_id', 'source_period_date',
        'correction_period_date', 'adjustment_type', 'field_name', 'before_value',
        'after_value', 'delta_value', 'affects_revenue', 'affects_receivable',
        'affects_cash', 'reason', 'status', 'submitted_by', 'submitted_by_name',
        'submitted_at', 'approved_by', 'approved_by_name', 'approved_at',
        'applied_by', 'applied_by_name', 'applied_at', 'rejected_by',
        'rejected_by_name', 'rejected_at', 'rejection_reason', 'idempotency_key', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'source_period_date' => 'date',
            'correction_period_date' => 'date',
            'before_value' => 'decimal:2',
            'after_value' => 'decimal:2',
            'delta_value' => 'decimal:2',
            'affects_revenue' => 'bool',
            'affects_receivable' => 'bool',
            'affects_cash' => 'bool',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'applied_at' => 'datetime',
            'rejected_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'id_pesanan', 'id_pesanan');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
