<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceAlertRule extends Model
{
    protected $table = 'finance_alert_rules';
    protected $primaryKey = 'id_finance_alert_rule';
    protected $fillable = ['rule_key','category','default_priority','is_enabled','config','description','created_by','created_by_name','updated_by','updated_by_name'];
    protected function casts(): array
    {
        return ['is_enabled' => 'bool', 'config' => 'array'];
    }
    public function alerts(): HasMany { return $this->hasMany(FinanceAlert::class, 'rule_id', 'id_finance_alert_rule'); }
}
