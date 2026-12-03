<?php

namespace App\Models\V2;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinanceTarget extends Model
{
    protected $table = 'finance_targets';
    protected $primaryKey = 'id_finance_target';
    protected $fillable = ['period_month','target_pendapatan_jasa','target_pendapatan_bersih','target_laba_bersih','status','notes','created_by','created_by_name','updated_by','updated_by_name'];
    protected function casts(): array
    {
        return ['target_pendapatan_jasa'=>'decimal:2','target_pendapatan_bersih'=>'decimal:2','target_laba_bersih'=>'decimal:2'];
    }
    public function revisions(): HasMany { return $this->hasMany(FinanceTargetRevision::class, 'finance_target_id', 'id_finance_target'); }
}
