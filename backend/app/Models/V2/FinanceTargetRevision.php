<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceTargetRevision extends Model
{
    protected $table = 'finance_target_revisions';
    protected $primaryKey = 'id_finance_target_revision';
    protected $fillable = ['finance_target_id','action','before_snapshot','after_snapshot','reason','actor_id','actor_name','occurred_at'];
    protected function casts(): array
    {
        return ['before_snapshot'=>'array','after_snapshot'=>'array','occurred_at'=>'datetime'];
    }
    public function target(): BelongsTo { return $this->belongsTo(FinanceTarget::class, 'finance_target_id', 'id_finance_target'); }
}
