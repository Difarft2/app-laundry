<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;

class PaymentAttemptEvent extends Model
{
    protected $table = 'payment_attempt_events';

    protected $primaryKey = 'id_attempt_event';

    protected $fillable = [
        'id_pembayaran',
        'id_pesanan',
        'action',
        'status_sebelumnya',
        'status_selanjutnya',
        'actor_id',
        'actor_name',
        'reason',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }
}
