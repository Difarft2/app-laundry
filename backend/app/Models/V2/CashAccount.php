<?php

namespace App\Models\V2;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashAccount extends Model
{
    use HasFactory;

    protected $table = 'cash_accounts';

    protected $primaryKey = 'id_cash_account';

    protected $fillable = [
        'kode_akun',
        'nama_akun',
        'tipe_akun',
        'deskripsi',
        'is_default',
        'is_active',
        'metadata',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'bool',
            'is_active' => 'bool',
            'metadata' => 'array',
        ];
    }

    public function openingBalances(): HasMany
    {
        return $this->hasMany(CashAccountOpeningBalance::class, 'cash_account_id', 'id_cash_account');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(CashLedgerEntry::class, 'cash_account_id', 'id_cash_account');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
