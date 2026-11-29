<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;

class RefundEvent extends Model
{
    protected $table = 'refund_events';

    protected $primaryKey = 'id_refund_event';

    protected $fillable = [
        'id_refund',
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
