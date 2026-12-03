<?php

namespace App\Models\V2;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceAlert extends Model
{
    protected $table = 'finance_alerts';
    protected $primaryKey = 'id_finance_alert';
    protected $fillable = [
        'rule_id','rule_key','category','priority','condition_status','condition_state','condition_signature',
        'episode_group_key','previous_alert_id','root_alert_id','active_dedup_key','entity_type','entity_id',
        'period_key','title','message','action_owner_role','action_owner_user_id','action_scope','source_url',
        'current_values','metadata','detected_at','last_observed_at','resolved_at','acknowledged_at','dismissed_at',
        'created_by','created_by_name','updated_by','updated_by_name',
    ];
    protected function casts(): array
    {
        return [
            'current_values' => 'array', 'metadata' => 'array',
            'detected_at' => 'datetime', 'last_observed_at' => 'datetime',
            'resolved_at' => 'datetime', 'acknowledged_at' => 'datetime', 'dismissed_at' => 'datetime',
        ];
    }
    public function rule(): BelongsTo { return $this->belongsTo(FinanceAlertRule::class, 'rule_id', 'id_finance_alert_rule'); }
    public function events(): HasMany { return $this->hasMany(FinanceAlertEvent::class, 'finance_alert_id', 'id_finance_alert'); }
    public function reads(): HasMany { return $this->hasMany(FinanceAlertRead::class, 'finance_alert_id', 'id_finance_alert'); }
    public function previous(): BelongsTo { return $this->belongsTo(self::class, 'previous_alert_id', 'id_finance_alert'); }
    public function root(): BelongsTo { return $this->belongsTo(self::class, 'root_alert_id', 'id_finance_alert'); }
}
