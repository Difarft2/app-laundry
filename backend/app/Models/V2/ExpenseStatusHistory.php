<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;

class ExpenseStatusHistory extends Model
{
    protected $table = 'expense_status_histories';

    protected $primaryKey = 'id_expense_status_history';

    protected $fillable = [
        'id_pengeluaran',
        'status_sebelumnya',
        'status_selanjutnya',
        'biaya_benar_dikeluarkan',
        'tidak_dapat_dikembalikan',
        'bukti_biaya',
        'reason',
        'actor_id',
        'actor_name',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'biaya_benar_dikeluarkan' => 'bool',
            'tidak_dapat_dikembalikan' => 'bool',
            'occurred_at' => 'datetime',
        ];
    }
}
