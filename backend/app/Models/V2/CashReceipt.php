<?php

namespace App\Models\V2;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashReceipt extends Model
{
    use HasFactory;

    protected $table = 'cash_receipts';

    protected $primaryKey = 'id_cash_receipt';

    protected $fillable = [
        'kode_receipt',
        'cash_account_id',
        'finance_category_id',
        'amount',
        'received_at',
        'source_type',
        'source_id',
        'reference',
        'idempotency_key',
        'description',
        'metadata',
        'actor_id',
        'actor_name',
        'status',
        'ledger_entry_id',
        'void_at',
        'void_by',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'received_at' => 'datetime',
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

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(CashLedgerEntry::class, 'ledger_entry_id', 'id_ledger_entry');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
