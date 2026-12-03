<?php

namespace App\Models\V2;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashAccountOpeningBalance extends Model
{
    use HasFactory;

    protected $table = 'cash_account_opening_balances';

    protected $primaryKey = 'id_opening_balance';

    protected $fillable = [
        'cash_account_id',
        'amount',
        'effective_date',
        'status',
        'superseded_by_id',
        'corrected_from_id',
        'reason',
        'evidence_ref',
        'created_by',
        'created_by_name',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'effective_date' => 'date',
            'recorded_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id', 'id_cash_account');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function correctedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrected_from_id', 'id_opening_balance');
    }
}
