<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceExpenseApprovalEvent extends Model
{
    protected $table = 'finance_expense_approval_events';
    protected $primaryKey = 'id_finance_expense_approval_event';
    protected $fillable = ['finance_expense_approval_id','action','from_status','to_status','reason','metadata','actor_id','actor_name','occurred_at'];
    protected function casts(): array { return ['metadata'=>'array','occurred_at'=>'datetime']; }
    public function approval(): BelongsTo { return $this->belongsTo(FinanceExpenseApproval::class, 'finance_expense_approval_id', 'id_finance_expense_approval'); }
}
