<?php

namespace App\Models\V2;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashTransfer extends Model
{
    use HasFactory;

    protected $table = 'cash_transfers';

    protected $primaryKey = 'id_transfer';

    protected $fillable = [
        'kode_transfer',
        'from_account_id',
        'to_account_id',
        'amount',
        'occurred_at',
        'description',
        'reference',
        'idempotency_key',
        'status',
        'out_ledger_entry_id',
        'in_ledger_entry_id',
        'actor_id',
        'actor_name',
        'void_at',
        'void_by',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
            'void_at' => 'datetime',
        ];
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'from_account_id', 'id_cash_account');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'to_account_id', 'id_cash_account');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(CashLedgerEntry::class, 'transfer_id', 'id_transfer');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
