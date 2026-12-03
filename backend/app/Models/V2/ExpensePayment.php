<?php

namespace App\Models\V2;

use App\Models\Pengeluaran;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpensePayment extends Model
{
    use HasFactory;

    protected $table = 'expense_payments';

    protected $primaryKey = 'id_expense_payment';

    protected $fillable = [
        'id_pengeluaran',
        'cash_account_id',
        'amount',
        'paid_at',
        'payment_method',
        'reference',
        'evidence',
        'note',
        'idempotency_key',
        'status',
        'ledger_entry_id',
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
            'paid_at' => 'datetime',
            'void_at' => 'datetime',
        ];
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Pengeluaran::class, 'id_pengeluaran', 'id_pengeluaran');
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id', 'id_cash_account');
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
