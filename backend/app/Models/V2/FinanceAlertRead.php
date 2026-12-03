<?php

namespace App\Models\V2;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceAlertRead extends Model
{
    protected $table = 'finance_alert_reads';
    protected $primaryKey = 'id_finance_alert_read';
    protected $fillable = ['finance_alert_id','user_id','read_at','read_channel'];
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
    public function alert(): BelongsTo { return $this->belongsTo(FinanceAlert::class, 'finance_alert_id', 'id_finance_alert'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
}
