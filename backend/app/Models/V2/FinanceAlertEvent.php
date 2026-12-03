<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceAlertEvent extends Model
{
    protected $table = 'finance_alert_events';
    protected $primaryKey = 'id_finance_alert_event';
    protected $fillable = ['finance_alert_id','action','from_status','to_status','from_condition_state','to_condition_state','reason','metadata','actor_id','actor_name','occurred_at'];
    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }
    public function alert(): BelongsTo { return $this->belongsTo(FinanceAlert::class, 'finance_alert_id', 'id_finance_alert'); }
}
