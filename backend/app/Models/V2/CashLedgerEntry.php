<?php

namespace App\Models\V2;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashLedgerEntry extends Model
{
    use HasFactory;

    protected $table = 'cash_ledger_entries';

    protected $primaryKey = 'id_ledger_entry';

    protected $fillable = [
        'cash_account_id',
        'direction',
        'entry_type',
        'source_type',
        'source_id',
        'source_ref',
        'amount',
        'occurred_at',
        'finance_category_id',
        'counterparty_account_id',
        'transfer_id',
        'idempotency_key',
        'description',
        'metadata',
        'actor_id',
        'actor_name',
        'status',
        'void_at',
        'void_by',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
            'metadata' => 'array',
            'void_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id', 'id_cash_account');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'finance_category_id', 'id_finance_category');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(CashTransfer::class, 'transfer_id', 'id_transfer');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
