<?php

namespace App\Models\V2;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceBudget extends Model
{
    protected $table = 'finance_budgets';
    protected $primaryKey = 'id_finance_budget';
    protected $fillable = ['period_month','category_id','category_name','amount','warning_threshold_percent','status','notes','created_by','created_by_name','updated_by','updated_by_name'];
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'warning_threshold_percent' => 'decimal:2'];
    }
    public function revisions(): HasMany { return $this->hasMany(FinanceBudgetRevision::class, 'finance_budget_id', 'id_finance_budget'); }
}
